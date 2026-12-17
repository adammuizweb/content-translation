<?php
declare(strict_types=1);

if (!ct_localized_media_supported()) return;

// Call only inside the owning save transaction. A preferred URL can change,
// but a previously issued URL must never start serving a different asset.
function ct_reserve_media_url(PDO|ResourceLifecycleDatabase $db, int $id, string $locale, string $slug): void {
    if (!$db->inTransaction()) throw new LogicException('Image URL reservation requires a transaction.');
    if ($id < 1 || $slug === '' || strlen($slug) > 191 || ct_media_alias_slug($slug) !== $slug) {
        throw new InvalidArgumentException(__('Invalid image URL slug.'));
    }
    $sqlite = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    $insert = 'INSERT INTO ct_media_urls (locale, slug, media_id) VALUES (?, ?, ?) ' . ($sqlite
        ? 'ON CONFLICT(locale, slug) DO NOTHING' : 'ON DUPLICATE KEY UPDATE media_id=media_id');
    $db->prepare($insert)->execute([$locale, $slug, $id]);
    $check = $db->prepare('SELECT media_id FROM ct_media_urls WHERE locale=? AND slug=?' . ($sqlite ? '' : ' FOR UPDATE'));
    $check->execute([$locale, $slug]);
    if ((int)$check->fetchColumn() !== $id) throw new InvalidArgumentException(__('This media URL slug is already in use for that language.'));
}

function ct_media_url_owner(PDO $pdo, string $locale, string $slug): int {
    $query = $pdo->prepare('SELECT media_id FROM ct_media_urls WHERE locale=? AND slug=?');
    $query->execute([$locale, $slug]);
    return (int)$query->fetchColumn();
}

add_filter('media_placement_path_id', static function ($id, string $path, array $context, PDO $pdo) {
    if ($id !== null || !ct_media_placement_picker($context)) return $id;
    $locale = ct_media_translation_context($pdo, $context);
    $slug = basename($path);
    if (!$locale || $slug === '' || ct_media_alias_slug($slug) !== $slug || ct_media_alias_url($locale, $slug) !== $path) return null;
    return ct_media_url_owner($pdo, $locale, $slug) ?: null;
}, 10, 4);

// Parse only for indexing. Never serialize the article through libxml: this
// would damage shortcodes, unrelated markup and code editor formatting.
function ct_inline_media(string $html, string $locale): array {
    if (stripos($html, 'data-media-id') === false) return [];
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $items = [];
    foreach ($dom->getElementsByTagName('img') as $img) {
        $id = $img->getAttribute('data-media-id');
        if (!ctype_digit($id) || (int)$id < 1 || $img->hasAttribute('data-media-removed')) continue;
        $src = $img->getAttribute('src');
        $key = $img->getAttribute('data-media-usage');
        $slug = $img->getAttribute('data-media-slug');
        if ($key !== '' && !preg_match('/\A[a-f0-9]{32}\z/', $key)) throw new InvalidArgumentException(__('Invalid image placement.'));
        if ($slug !== '' && ($key === '' || strlen($slug)>191 || ct_media_alias_slug($slug)!==$slug)) throw new InvalidArgumentException(__('Invalid image URL slug.'));
        if ($key === '') $key = 'legacy-' . count($items);
        if (strlen($img->getAttribute('data-caption')) > 65535 || strlen($img->getAttribute('alt')) > 65535
            || strlen($img->getAttribute('title')) > 65535) throw new InvalidArgumentException(__('Invalid image metadata.'));
        if (isset($items[$key])) throw new InvalidArgumentException(__('Duplicate image placement. Insert the image again.'));
        $alias = basename($src);
        if ($src !== ct_media_alias_url($locale, $alias) || ct_media_alias_slug($alias) !== $alias) $alias = '';
        $items[$key] = ['id'=>(int)$id, 'src'=>$src, 'alias'=>$alias, 'slug'=>$slug, 'role'=>'inline',
            'title'=>$img->getAttribute('title'), 'alt'=>$img->getAttribute('alt'), 'caption'=>$img->getAttribute('data-caption')];
    }
    return $items;
}

function ct_media_featured_fields(array $input): array {
    $fields = [];
    foreach (['title'=>4096,'alt'=>4096,'caption'=>65535,'slug'=>191] as $field=>$limit) {
        $name = 'featured_' . $field . '_override';
        $value = !empty($input[$name.'_enabled']) ? ($input[$name] ?? '') : null;
        if ($value !== null && (!is_string($value) || strlen($value)>$limit)) throw new InvalidArgumentException(__('Invalid image metadata.'));
        $fields[$field] = $field === 'slug' && $value !== null ? ct_media_alias_slug($value) : $value;
    }
    $fields['slug'] ??= '';
    return $fields;
}

function ct_sync_media_usages(PDO $pdo, int $postId, string $locale, string $html, int $featuredId, array $featured, int $actor): void {
    if (!$pdo->inTransaction()) throw new LogicException('Content save transaction required.');
    $items = ct_inline_media($html, $locale);
    if ($featuredId > 0) $items['featured'] = ['id'=>$featuredId, 'role'=>'featured'] + $featured;
    uasort($items, static fn($a,$b) => $a['id'] <=> $b['id']);
    $pdo->prepare('DELETE FROM ct_media_usages WHERE post_id=? AND locale=?')->execute([$postId, $locale]);
    $write = $pdo->prepare('INSERT INTO ct_media_usages (post_id,locale,usage_key,role,media_id,slug,title_override,alt_override,caption_override) VALUES (?,?,?,?,?,?,?,?,?)');
    $rows = [];
    foreach ($items as $key=>$item) {
        $id = $item['id'];
        $slug = (string)($item['slug'] ?? '');
        $custom = $slug !== '' || ($item['role']==='featured' && (isset($item['title']) || isset($item['alt']) || isset($item['caption'])));
        if (!array_key_exists($id, $rows)) $rows[$id] = ct_media_public_row($pdo, $id, $locale, true);
        $row = $rows[$id];
        if (!$row) {
            if ($custom || ($item['role']==='inline' && !str_starts_with((string)$key, 'legacy-'))) {
                throw new InvalidArgumentException(__('This media is not available for the content language.'));
            }
            continue;
        }
        if ($item['role']==='inline' && $item['src'] !== media_client_url($row, false)
            && ($item['alias']==='' || ct_media_url_owner($pdo, $locale, $item['alias']) !== $id)) {
            if ($custom) throw new InvalidArgumentException(__('Image URL does not match the selected media.'));
            continue;
        }
        if ($custom) {
            if (!ct_user_can_workspace($pdo, $actor) || !ct_user_has_locale_edit_grant($pdo, $actor, $locale, true)
                || !media_user_can_read($pdo, $actor, $row) || ($slug !== '' && media_public_file_descriptor($row) === null)) {
                throw new InvalidArgumentException(__('Cannot customize this image in this language.'));
            }
            if ($slug !== '') {
                if (ct_media_url_owner($pdo,$locale,$slug) !== $id
                    && !user_can($pdo,$actor,'core.media.update',['owner_id'=>(int)$row['user_id']])) {
                    throw new InvalidArgumentException(__('Cannot customize this image in this language.'));
                }
                ct_reserve_media_url($pdo, $id, $locale, $slug);
            }
        }
        $write->execute([$postId,$locale,$key,$item['role'],$id,$slug !== '' ? $slug : null,$item['title'] ?? null,$item['alt'] ?? null,$item['caption'] ?? null]);
    }
}

function ct_featured_usage(PDO $pdo, int $postId, string $locale): ?array {
    $stmt = $pdo->prepare("SELECT * FROM ct_media_usages WHERE post_id=? AND locale=? AND usage_key='featured'");
    $stmt->execute([$postId,$locale]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

// Run after the alternate-language authoring workflow has decided where the
// submitted HTML actually lives. Never trust a submitted post or locale ID.
function ct_sync_source_media(int $postId, PDO $pdo, bool $adding): void {
    $stmt = $pdo->prepare('SELECT content,thumbnail_media_id FROM posts WHERE id=?');
    $stmt->execute([$postId]);
    $post = $stmt->fetch(PDO::FETCH_ASSOC);
    $locale = content_default_locale();
    if ($adding && ($workflow=ct_post_workflow($pdo,$postId))) {
        $locale = $workflow['author_locale'];
        $stmt = $pdo->prepare('SELECT content FROM post_translations WHERE post_id=? AND locale=?');
        $stmt->execute([$postId,$locale]);
        $post['content'] = $stmt->fetchColumn();
    }
    $fields = [];
    if (!isset($_POST['ct_usage_locale'])) {
        $existing = ct_featured_usage($pdo, $postId, $locale);
        if ($existing && (int)$existing['media_id']===(int)$post['thumbnail_media_id']) {
            foreach (['title','alt','caption'] as $field) $fields[$field]=$existing[$field.'_override'];
            $fields['slug']=$existing['slug'];
        }
    } elseif ($_POST['ct_usage_locale'] !== $locale || !ct_user_can_workspace($pdo)
        || !ct_user_has_locale_edit_grant($pdo,ct_current_user_id(),$locale,true)) {
        throw new InvalidArgumentException(__('Image language changed. Reload the editor.'));
    } else {
        $fields = ct_media_featured_fields($_POST);
    }
    ct_sync_media_usages($pdo,$postId,$locale,(string)$post['content'],(int)$post['thumbnail_media_id'],$fields,ct_current_user_id());
}

foreach (['post','page'] as $resourceType) {
    foreach (['add','edit'] as $operation) {
        add_action("admin_{$resourceType}_before_{$operation}_commit", static function ($id, PDO $pdo) use ($operation): void {
            try {
                ct_sync_source_media((int)$id, $pdo, $operation === 'add');
            } catch (InvalidArgumentException $error) {
                if (!class_exists('ContentEditorValidationException')) throw $error;
                throw new ContentEditorValidationException($error->getMessage(), 0, $error);
            }
        }, 15, 2);
    }
}
unset($resourceType,$operation);

// Resolve through media_data so Core's second, independent verification of
// featured identity and URL sees the same scoped projection.
add_filter('media_data', static function (array $data, array $row, array $context, PDO $pdo): array {
    $postId = (int)($context['resource_id'] ?? 0);
    $locale = (string)($context['content_locale'] ?? '');
    if ($postId<=0 || $locale==='' || ($context['field'] ?? '')!=='featured' || !str_starts_with($context['surface'] ?? '', 'frontend')
        || empty($data['extensions']['content_translation']['available'])) return $data;
    $usage = ct_featured_usage($pdo,$postId,$locale);
    if (!$usage || (int)$usage['media_id'] !== (int)$row['id']) return $data;
    foreach (['title','alt','caption'] as $field) if ($usage[$field.'_override']!==null) $data[$field]=$usage[$field.'_override'];
    if ($usage['slug'] !== null && media_public_file_descriptor($row)!==null) $data['url']=ct_media_alias_url($locale,$usage['slug']);
    return $data;
}, 15, 4);

// Keep the editor's original src usable while a slug is only a draft. On
// output, replace just that attribute, never serialize or execute other HTML.
function ct_project_inline_urls(PDO $pdo, int $postId, string $locale, string $html): string {
    if ($postId < 1 || !str_contains($html,'data-media-slug')) return $html;
    $query = $pdo->prepare("SELECT u.usage_key,u.media_id,u.slug FROM ct_media_usages u
        JOIN ct_media_urls a ON a.media_id=u.media_id AND a.locale=u.locale AND a.slug=u.slug
        WHERE u.post_id=? AND u.locale=? AND u.role='inline'");
    $query->execute([$postId,$locale]);
    $urls = $query->fetchAll(PDO::FETCH_UNIQUE|PDO::FETCH_ASSOC);
    if (!$urls) return $html;
    $tags = <<<'REGEX'
~<!--.*?-->(*SKIP)(*F)|<(script|style|textarea|title)\b.*?</\1\s*>(*SKIP)(*F)|<img\s+(?:[^'"<>]++|"[^"]*"|'[^']*')*+>~is
REGEX;
    return preg_replace_callback($tags, static function(array $match) use ($urls,$locale): string {
        $tag = $match[0];
        if (!str_contains($tag, 'data-media-slug')) return $tag;
        preg_match_all('~\s+([\w:-]+)\s*=\s*([\'\"])(.*?)\2~s', $tag, $attrs, PREG_SET_ORDER|PREG_OFFSET_CAPTURE);
        $values=[];
        foreach ($attrs as $attr) $values[strtolower($attr[1][0])] = $attr[3];
        $url = $urls[$values['data-media-usage'][0] ?? ''] ?? null;
        if (!$url || !isset($values['src']) || $url['slug'] !== ($values['data-media-slug'][0] ?? '')
            || (string)$url['media_id'] !== ($values['data-media-id'][0] ?? '')) return $tag;
        [$src,$offset]=$values['src'];
        return substr_replace($tag,ct_media_alias_url($locale,$url['slug']),$offset,strlen($src));
    }, $html) ?? $html;
}

add_filter('post_content', static function ($html,$post) {
    $pdo=$GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO || !is_string($html) || !in_array($post['type'] ?? '', ['article','page'],true)) return $html;
    return ct_project_inline_urls($pdo,(int)($post['id'] ?? 0),$GLOBALS['ct_request_locale'] ?? content_default_locale(),$html);
}, 9, 2);

add_action('media_admin_detail_after_fields', static function (array $row,array $data,array $context,PDO $pdo): void {
    if (!ct_user_can_workspace($pdo)) return;
    $stmt=$pdo->prepare('SELECT u.locale,u.role,p.id,p.title,p.type,p.created_by,pt.title AS localized_title
        FROM ct_media_usages u JOIN posts p ON p.id=u.post_id AND p.is_deleted=0
        LEFT JOIN post_translations pt ON pt.post_id=u.post_id AND pt.locale=u.locale
        WHERE u.media_id=? ORDER BY p.id DESC,u.locale LIMIT 100');
    $stmt->execute([(int)$row['id']]);
    $list=[];
    foreach ($stmt as $post) {
        if (!ct_user_can_view_post_representation($pdo,$post) || !ct_user_has_locale_edit_grant($pdo,ct_current_user_id(),$post['locale'])) continue;
        $label=$post['role']==='inline' ? __('Inline image') : __('Featured image');
        $list[]='<li>'.htmlspecialchars(($post['localized_title'] ?? $post['title']).' · '.$post['locale'].' · '.$label,ENT_QUOTES).'</li>';
    }
    if ($list) echo '<details><summary>'.htmlspecialchars(__('Used in'),ENT_QUOTES).'</summary><ul>'.implode('',$list).'</ul></details>';
}, 20, 4);

add_action('content_editor_after', static function (array $context,array $post,PDO $pdo): void {
    if (!in_array($context['resource_type'] ?? '', ['article','page'],true) || !ct_user_can_workspace($pdo)) return;
    $id=(int)($context['resource_id'] ?? 0);
    $locale=$id ? ct_post_source_locale($pdo,$post) : ct_author_default_locale($pdo,ct_current_user_id());
    if (!ct_user_has_locale_edit_grant($pdo,ct_current_user_id(),$locale)) return;
    ct_render_media_usage_editor($locale, $id ? ct_featured_usage($pdo,$id,$locale) : null);
}, 10, 3);

function ct_render_media_usage_editor(string $locale, ?array $usage): void {
    $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    ?>
    <div hidden data-featured-placement data-media-id="<?= (int)($usage['usage_media_id'] ?? $usage['media_id'] ?? 0) ?>" data-unavailable="<?= $esc(__('This media is not available for the content language.')) ?>">
      <input type="hidden" name="ct_usage_locale" value="<?= $esc($locale) ?>">
      <?php foreach (['slug','title','alt','caption'] as $name):
          $value = $name === 'slug' ? ($usage['usage_slug'] ?? $usage['slug'] ?? null) : ($usage[$name.'_override'] ?? null); ?>
          <input name="featured_<?= $name ?>_override_enabled" value="<?= $value !== null ? '1' : '0' ?>">
          <textarea name="featured_<?= $name ?>_override"><?= $esc((string)$value) ?></textarea>
      <?php endforeach; ?>
    </div>
    <?php
}

add_action('media_placement_fields', static function (array $context, PDO $pdo): void {
    $locale = ct_media_translation_context($pdo, $context);
    if (!$locale || !ct_media_placement_picker($context) || !ct_user_can_workspace($pdo)
        || !ct_user_has_locale_edit_grant($pdo, ct_current_user_id(), $locale)) return;
    ?>
    <div hidden role="status" data-ct-origin
         data-missing="<?= htmlspecialchars(__('Showing {source} because the {target} translation has not been added yet.'), ENT_QUOTES) ?>"
         data-draft="<?= htmlspecialchars(__('Showing {source} because the {target} translation is still a draft.'), ENT_QUOTES) ?>"
         data-stale="<?= htmlspecialchars(__('Showing {source} because the {target} translation needs updating.'), ENT_QUOTES) ?>"
         data-local="<?= htmlspecialchars(__('This content only'), ENT_QUOTES) ?>"
         data-filename="<?= htmlspecialchars(__('File name'), ENT_QUOTES) ?>"></div>
    <label data-media-field="slug"><?= htmlspecialchars(__('Image URL slug (optional)'), ENT_QUOTES) ?>
      <input name="ct_slug" type="text" maxlength="191" autocomplete="off" data-base="<?= htmlspecialchars(rtrim(ct_media_alias_url($locale, ''), '/') . '/', ENT_QUOTES) ?>">
    </label>
    <output data-ct-url></output>
    <?php
}, 10, 2);
