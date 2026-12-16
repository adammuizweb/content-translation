<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/helpers.php';

$failures = [];
$check = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? 'PASS' : 'FAIL') . ' ' . $message . PHP_EOL;
    if (!$condition) $failures[] = $message;
};

$source = [
    'id' => 17,
    'title' => 'Source article',
    'slug' => 'source-article',
    'content' => '<p>Source</p>',
    'created_at' => '2026-12-01 08:00:00',
    'updated_at' => '2026-12-02 09:00:00',
];
$translation = [
    'title' => 'Artikel terjemahan',
    'slug' => 'artikel-terjemahan',
    'content' => '<p>Terjemahan</p>',
    'status' => 'published',
    'created_at' => '2026-12-10 07:15:00',
    'updated_at' => '2026-12-15 10:30:00',
];
$localized = ct_apply_published_translation($source, $translation, 'id');

$check(($localized['updated_at'] ?? null) === $translation['updated_at'],
    'published translation timestamp becomes the effective modified time');
$check(($localized['ct_source_updated_at'] ?? null) === $source['updated_at'],
    'localized post retains the source modified time explicitly');
$check(($localized['created_at'] ?? null) === $translation['created_at']
    && ($localized['ct_source_created_at'] ?? null) === $source['created_at'],
    'published translation uses its own creation time and retains the source creation time');
$check(($localized['title'] ?? null) === $translation['title']
    && ($localized['ct_locale'] ?? null) === 'id'
    && ($localized['ct_translated_slug'] ?? null) === $translation['slug'],
    'localized overlay retains its existing content and route behavior');

$second = $translation;
$second['updated_at'] = '2026-12-16 11:45:00';
$reapplied = ct_apply_published_translation($localized, $second, 'id');
$check(($reapplied['updated_at'] ?? null) === $second['updated_at']
    && ($reapplied['ct_source_updated_at'] ?? null) === $source['updated_at']
    && ($reapplied['ct_source_created_at'] ?? null) === $source['created_at'],
    'reapplying an overlay never replaces the preserved source timestamps');

$withoutTimestamp = $translation;
unset($withoutTimestamp['updated_at']);
$fallback = ct_apply_published_translation($source, $withoutTimestamp, 'id');
$check(($fallback['updated_at'] ?? null) === $source['updated_at']
    && !array_key_exists('ct_source_updated_at', $fallback),
    'missing localized timestamp safely retains the source modified time');

$withoutCreatedAt = $translation;
unset($withoutCreatedAt['created_at']);
$createdFallback = ct_apply_published_translation($source, $withoutCreatedAt, 'id');
$check(($createdFallback['created_at'] ?? null) === $source['created_at']
    && !array_key_exists('ct_source_created_at', $createdFallback),
    'missing localized creation time safely retains the source creation time');

$check($source['created_at'] === '2026-12-01 08:00:00' && $source['updated_at'] === '2026-12-02 09:00:00',
    'localized projections do not mutate source timestamps');

$helpers = (string)file_get_contents(dirname(__DIR__) . '/includes/helpers.php');
$dateMigration = (string)file_get_contents(dirname(__DIR__) . '/migrations/0006-post-translation-datetimes.php');
$check(str_contains($helpers, 'return $translation ? ct_apply_published_translation($post, $translation, $locale) : $post;'),
    'frontend overlay applies the localized timestamp projection');
$check(str_contains($helpers, 'updated_at = IF(? = 1, VALUES(updated_at), CURRENT_TIMESTAMP)')
    && str_contains($helpers, 'created_at = IF(? = 1, VALUES(created_at), created_at)'),
    'translation saves accept authorized explicit dates and otherwise advance modified time');
$check(str_contains($dateMigration, 'MODIFY created_at DATETIME NOT NULL')
    && str_contains($dateMigration, 'MODIFY updated_at DATETIME NOT NULL'),
    'append-only migration aligns translation date range with Core content dates');

if ($failures !== []) {
    fwrite(STDERR, count($failures) . " assertion(s) failed.\n");
    exit(1);
}
echo "RESULT: ALL PASS\n";
