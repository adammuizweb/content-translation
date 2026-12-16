<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    // The previous table remains the preferred alias per language. The URL
    // registry owns the namespace across preferred, historical and inline URLs.
    $pdo->exec("CREATE TABLE IF NOT EXISTS ct_media_urls (
        locale VARCHAR(16) NOT NULL,
        slug VARCHAR(191) NOT NULL,
        media_id INT UNSIGNED NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (locale, slug),
        KEY idx_ct_urls_media (media_id, locale),
        CONSTRAINT fk_ct_urls_media FOREIGN KEY (media_id) REFERENCES media(id) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec('INSERT INTO ct_media_urls (locale, slug, media_id)
        SELECT a.locale, a.slug, a.media_id FROM ct_media_aliases a
        LEFT JOIN ct_media_urls u ON u.locale=a.locale AND u.slug=a.slug AND u.media_id=a.media_id
        WHERE u.media_id IS NULL');
    $pdo->exec("CREATE TABLE IF NOT EXISTS ct_media_usages (
        post_id INT UNSIGNED NOT NULL,
        locale VARCHAR(16) NOT NULL,
        usage_key VARCHAR(64) NOT NULL,
        role ENUM('inline','featured') NOT NULL,
        media_id INT UNSIGNED NOT NULL,
        slug VARCHAR(191) NULL,
        title_override TEXT NULL,
        alt_override TEXT NULL,
        caption_override TEXT NULL,
        PRIMARY KEY (post_id, locale, usage_key),
        KEY idx_ct_usage_media (media_id, locale),
        CONSTRAINT fk_ct_usage_media FOREIGN KEY (media_id) REFERENCES media(id) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT fk_ct_usage_post FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Index only verifiable historic references. In particular, never grant a
    // missing slug to an ID merely because that pair appears in authored HTML.
    $source = content_default_locale();
    $insert = $pdo->prepare('INSERT INTO ct_media_usages (post_id,locale,usage_key,role,media_id)
        SELECT ?,?,?,?,m.id FROM media m WHERE m.id=? AND m.is_deleted=0
        AND m.visibility=\'public\' AND m.storage_disk=\'public\' AND m.access_scope=\'public\'
        AND (? IS NULL OR BINARY m.url=? OR EXISTS (SELECT 1 FROM ct_media_urls a WHERE a.media_id=m.id AND a.locale=? AND a.slug=?))
        ON DUPLICATE KEY UPDATE usage_key=VALUES(usage_key)');
    $posts = $pdo->prepare("SELECT id,content,thumbnail_media_id FROM posts WHERE id>? AND type IN ('article','page') AND is_deleted=0 ORDER BY id LIMIT 50");
    $translations = $pdo->prepare("SELECT t.locale,t.content,f.mode,f.media_id FROM post_translations t
        LEFT JOIN ct_post_featured_media f ON f.post_id=t.post_id AND f.locale=t.locale AND f.role='featured'
        WHERE t.post_id=?");
    $last = 0;
    do {
        $posts->execute([$last]);
        $batch = $posts->fetchAll(PDO::FETCH_ASSOC);
        foreach ($batch as $post) {
            $last = (int)$post['id'];
            $translations->execute([$last]);
            $variants = $translations->fetchAll(PDO::FETCH_ASSOC);
            $variants[] = ['locale'=>$source, 'content'=>$post['content']];
            foreach ($variants as $variant) {
                $locale = $variant['locale'];
                $featured = match ($variant['mode'] ?? 'inherit') {
                    'media' => $variant['media_id'], 'none' => null, default => $post['thumbnail_media_id'],
                };
                if ($featured) $insert->execute([$last,$locale,'featured','featured',$featured,null,null,$locale,null]);
                $html = (string)$variant['content'];
                if (stripos($html,'data-media-id') === false) continue;
                $dom = new DOMDocument();
                $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
                $index = 0;
                foreach ($dom->getElementsByTagName('img') as $img) {
                    $id = $img->getAttribute('data-media-id');
                    if (!ctype_digit($id) || (int)$id < 1 || $img->hasAttribute('data-media-removed')) continue;
                    $src = $img->getAttribute('src');
                    $prefix = ($locale===$source ? '' : '/'.$locale).'/media/';
                    $slug = $src===$prefix.basename($src).'/' ? basename($src) : null;
                    $insert->execute([$last,$locale,'legacy-'.$index++,'inline',$id,$src,$src,$locale,$slug]);
                }
            }
        }
    } while (count($batch)===50);
};
