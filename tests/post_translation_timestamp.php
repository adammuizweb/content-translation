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
    'updated_at' => '2026-12-15 10:30:00',
];
$localized = ct_apply_published_translation($source, $translation, 'id');

$check(($localized['updated_at'] ?? null) === $translation['updated_at'],
    'published translation timestamp becomes the effective modified time');
$check(($localized['ct_source_updated_at'] ?? null) === $source['updated_at'],
    'localized post retains the source modified time explicitly');
$check(($localized['created_at'] ?? null) === $source['created_at'],
    'localized overlay preserves the source publication time');
$check(($localized['title'] ?? null) === $translation['title']
    && ($localized['ct_locale'] ?? null) === 'id'
    && ($localized['ct_translated_slug'] ?? null) === $translation['slug'],
    'localized overlay retains its existing content and route behavior');

$second = $translation;
$second['updated_at'] = '2026-12-16 11:45:00';
$reapplied = ct_apply_published_translation($localized, $second, 'id');
$check(($reapplied['updated_at'] ?? null) === $second['updated_at']
    && ($reapplied['ct_source_updated_at'] ?? null) === $source['updated_at'],
    'reapplying an overlay never replaces the preserved source timestamp');

$withoutTimestamp = $translation;
unset($withoutTimestamp['updated_at']);
$fallback = ct_apply_published_translation($source, $withoutTimestamp, 'id');
$check(($fallback['updated_at'] ?? null) === $source['updated_at']
    && !array_key_exists('ct_source_updated_at', $fallback),
    'missing localized timestamp safely retains the source modified time');

$helpers = (string)file_get_contents(dirname(__DIR__) . '/includes/helpers.php');
$check(str_contains($helpers, 'return $translation ? ct_apply_published_translation($post, $translation, $locale) : $post;'),
    'frontend overlay applies the localized timestamp projection');
$check(str_contains($helpers, 'updated_at = CURRENT_TIMESTAMP'),
    'each translation save advances its modified time like the Core article editor');

if ($failures !== []) {
    fwrite(STDERR, count($failures) . " assertion(s) failed.\n");
    exit(1);
}
echo "RESULT: ALL PASS\n";
