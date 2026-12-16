<?php
declare(strict_types=1);

// Local maintenance only. An editor's HTML is evidence, never authorization
// to claim arbitrary URLs. Only an explicit, unambiguous tuple can be restored.
if (PHP_SAPI !== 'cli') exit;
$root = dirname(__DIR__, 3);
require $root . '/app/bootstrap_core.php';
require_once $root . '/plugins/index.php';
plugin_load_active();
if (!function_exists('ct_inline_media') || !plugin_is_active('content-translation')) throw new RuntimeException('Active plugin required.');
$args = getopt('', ['media:', 'locale:', 'restore:', 'apply']);
$id = filter_var($args['media'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$locale = $args['locale'] ?? '';
$slug = $args['restore'] ?? '';
$apply = isset($args['apply']);
if (!$id || !is_string($locale) || !ct_media_locale_is_valid($pdo,$locale) || !is_string($slug)
    || strlen($slug)>191 || ct_media_alias_slug($slug)!==$slug || ($apply && $slug==='')) {
    throw new InvalidArgumentException('Use --media=ID --locale=LANG [--restore=SLUG [--apply]]');
}
$source = $locale===content_default_locale();
$sql = $source
    ? "SELECT id,content FROM posts WHERE type IN ('article','page') AND is_deleted=0 AND status='published' AND content LIKE ? ORDER BY id"
    : "SELECT p.id,t.content FROM posts p JOIN post_translations t ON p.id=t.post_id WHERE t.locale=? AND p.type IN ('article','page') AND p.is_deleted=0 AND t.status='published' AND t.content LIKE ? ORDER BY p.id";
$pdo->beginTransaction();
try {
    $stmt=$pdo->prepare($sql . ($apply ? ' FOR UPDATE' : ''));
    $needle = $slug==='' ? '%data-media-id%' : '%'.ct_media_alias_url($locale,$slug).'%';
    $stmt->execute($source ? [$needle] : [$locale,$needle]);
    $matches=[];
    while ($post=$stmt->fetch(PDO::FETCH_ASSOC)) {
        foreach (ct_inline_media($post['content'],$locale) as $key=>$item) {
            $alias=$item['alias'];
            if ($slug!=='' && $slug!==$alias) continue;
            if ($item['id']!==$id) {
                if ($slug!=='') throw new RuntimeException('Ambiguous media identity.');
                continue;
            }
            $matches[]=[(int)$post['id'],$key,$item];
        }
    }
    $media=ct_media_public_row($pdo,$id,$locale,$apply);
    if (!$media || !media_public_file_descriptor($media)) throw new RuntimeException('Managed, available public image required.');
    $preferred=ct_media_alias($pdo,$id,$locale)['slug'] ?? null;
    foreach ($matches as [$postId,$key,$item]) {
        $alias=$item['alias'];
        $owner=$alias!=='' ? ct_media_url_owner($pdo,$locale,$alias) : null;
        echo json_encode(['post_id'=>$postId,'media_id'=>$id,'locale'=>$locale,'preferred'=>$preferred,'referenced'=>$alias,'owner'=>$owner],JSON_THROW_ON_ERROR).PHP_EOL;
        if ($slug==='') continue;
        if ($owner && $owner!==$id) throw new RuntimeException('URL belongs to another media item.');
        if (!$apply) continue;
        ct_reserve_media_url($pdo,$id,$locale,$slug);
        $index=$pdo->prepare('SELECT media_id FROM ct_media_usages WHERE post_id=? AND locale=? AND usage_key=? FOR UPDATE');
        $index->execute([$postId,$locale,$key]);
        $existing=$index->fetchColumn();
        if ($existing && (int)$existing!==$id) throw new RuntimeException('Conflicting placement.');
        if (!$existing) $pdo->prepare("INSERT INTO ct_media_usages (post_id,locale,usage_key,role,media_id,title_override,alt_override,caption_override) VALUES (?,?,?,'inline',?,?,?,?)")
            ->execute([$postId,$locale,$key,$id,$item['title'],$item['alt'],$item['caption']]);
    }
    if ($slug!=='' && !$matches) throw new RuntimeException('No published placement matches this exact tuple.');
    if ($apply) $pdo->commit(); else $pdo->rollBack();
    echo ($apply ? 'Restored' : 'Dry run') . ': ' . count($matches) . " placement(s).\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
