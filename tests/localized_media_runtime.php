<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$core = getenv('CORE_ROOT') ?: getenv('JY_ROOT');
if ($core === false || $core === '') {
    $consumerRoot = dirname($root, 2);
    if (is_file($consumerRoot . '/cfg/helpers/hooks.php')) {
        $core = $consumerRoot;
    } else {
        $candidate = $root;
        $core = '';
        for ($depth = 0; $depth < 6; $depth++) {
            $candidate = dirname($candidate);
            if (is_file($candidate . '/jyavani.lan/cfg/helpers/hooks.php')) {
                $core = $candidate . '/jyavani.lan';
                break;
            }
        }
    }
}
if ($core === '') throw new RuntimeException('Compatible Core test root not found.');
$publicFixture = sys_get_temp_dir() . '/ct-media-public-' . bin2hex(random_bytes(8));
mkdir($publicFixture . '/static/img', 0770, true);
define('PUBLIC_PATH', $publicFixture);
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true);
file_put_contents($publicFixture . '/static/img/one.png', $png);
file_put_contents($publicFixture . '/static/img/two.png', $png);
register_shutdown_function(static function () use ($publicFixture): void {
    @unlink($publicFixture . '/static/img/one.png');
    @unlink($publicFixture . '/static/img/two.png');
    @rmdir($publicFixture . '/static/img');
    @rmdir($publicFixture . '/static');
    @rmdir($publicFixture);
});
require_once $core . '/cfg/helpers/hooks.php';
require_once $core . '/cfg/helpers/resource_lifecycle.php';
require_once $core . '/cfg/helpers/asset_lifecycle.php';
require_once $core . '/cfg/helpers/media_helpers.php';

function content_default_locale(): string { return 'en'; }
function app_site_origin(?PDO $pdo = null): string { return 'https://example.test'; }
function content_locale_presets(): array { return ['en' => 'English', 'id' => 'Indonesian', 'de' => 'German']; }
function __(string $source): string { return $source; }
function ct_content_locales(PDO $pdo): array { return ['en', 'id', 'de']; }
function ct_post_source_locale(PDO $pdo, array $post): string { return 'id'; }
function ct_translation_row_state_token(?array $row): string { return hash('sha256', json_encode($row ?? ['missing' => true])); }
function ct_current_user_id(): int { return 7; }
function ct_user_can_workspace(PDO $pdo, ?int $userId = null): bool { return true; }
function user_can(PDO $pdo, int $userId, string $permission, array $context = []): bool {
    return ($GLOBALS['ct_denied_permission'] ?? null) !== $permission;
}
function ct_user_has_locale_edit_grant(PDO $pdo, int $userId, string $locale, bool $lock = false): bool {
    $GLOBALS['ct_test_grants'][] = [$locale, $lock];
    return true;
}
require_once dirname(__DIR__) . '/includes/media.php';
require_once dirname(__DIR__) . '/includes/media-usages.php';

$failures = [];
$checks = 0;
$check = static function (bool $condition, string $message) use (&$failures, &$checks): void {
    $checks++;
    echo ($condition ? 'PASS' : 'FAIL') . ' ' . $message . PHP_EOL;
    if (!$condition) $failures[] = $message;
};
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE media (id INTEGER PRIMARY KEY, url TEXT, filename TEXT, mime TEXT, ext TEXT, size INTEGER, width INTEGER, height INTEGER, title TEXT, alt TEXT, caption TEXT, credit TEXT, target_url TEXT, target_attribute TEXT, visibility TEXT, storage_disk TEXT, storage_path TEXT, access_scope TEXT, is_downloadable INTEGER, user_id INTEGER, is_deleted INTEGER)');
$pdo->exec('CREATE TABLE ct_media_profiles (media_id INTEGER PRIMARY KEY, metadata_source_locale TEXT, availability_policy TEXT, source_fingerprint TEXT, created_by INTEGER, updated_by INTEGER, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE ct_media_available_locales (media_id INTEGER, locale TEXT, PRIMARY KEY(media_id, locale))');
$pdo->exec('CREATE TABLE ct_media_translations (media_id INTEGER, locale TEXT, title TEXT NULL, alt TEXT NULL, alt_mode TEXT, caption TEXT NULL, credit TEXT NULL, status TEXT, source_fingerprint TEXT, PRIMARY KEY(media_id, locale))');
$pdo->exec('CREATE TABLE ct_media_aliases (media_id INTEGER, locale TEXT, slug TEXT, created_by INTEGER, updated_by INTEGER, created_at TEXT, updated_at TEXT, PRIMARY KEY(media_id, locale), UNIQUE(locale, slug))');
$pdo->exec('CREATE TABLE ct_post_featured_media (post_id INTEGER, locale TEXT, role TEXT, mode TEXT, media_id INTEGER NULL, alt_override TEXT NULL, caption_override TEXT NULL, source_fingerprint TEXT, updated_by INTEGER, created_at TEXT, updated_at TEXT, PRIMARY KEY(post_id, locale, role))');
$pdo->exec('CREATE TABLE ct_media_urls (locale TEXT, slug TEXT, media_id INTEGER, PRIMARY KEY(locale,slug))');
$pdo->exec('CREATE TABLE ct_media_usages (post_id INTEGER, locale TEXT, usage_key TEXT, role TEXT, media_id INTEGER, slug TEXT, title_override TEXT, alt_override TEXT, caption_override TEXT, PRIMARY KEY(post_id,locale,usage_key))');
$pdo->exec('CREATE TABLE posts (id INTEGER PRIMARY KEY, is_deleted INTEGER, status TEXT DEFAULT \'published\', title TEXT, type TEXT, created_by INTEGER)');
$pdo->exec('CREATE TABLE post_translations (post_id INTEGER, locale TEXT, status TEXT, title TEXT)');
$pdo->exec("INSERT INTO media VALUES (1, '/media/one.jpg', 'one.jpg', 'image/jpeg', 'jpg', 1, 10, 10, 'Asli', 'Alt asli', 'Caption asli', 'Credit asli', NULL, NULL, 'public', 'public', 'one.png', 'public', 1, 1, 0)");
$pdo->exec("INSERT INTO media VALUES (3, '/media/two.jpg', 'two.jpg', 'image/jpeg', 'jpg', 1, 10, 10, 'Original', 'Original alt', '', '', NULL, NULL, 'public', 'public', 'two.png', 'public', 1, 1, 0)");
$row = media_load_live($pdo, 1);
$fingerprint = ct_media_source_fingerprint($row);
$pdo->prepare("INSERT INTO ct_media_profiles VALUES (1, 'id', 'all', ?, 1, 1, NULL, NULL)")->execute([$fingerprint]);
$pdo->prepare("INSERT INTO ct_media_translations VALUES (1, 'de', NULL, NULL, 'decorative', '', NULL, 'published', ?)")->execute([$fingerprint]);

$newRow = media_load_live($pdo, 3);
$newContext = ['surface' => 'admin.content.translation', 'consumer' => 'post', 'resource_id' => 92, 'field' => 'featured', 'content_locale' => 'de', 'selection_mode' => 'review'];
ob_start();
do_action('media_admin_upload_fields', $newContext, $pdo);
$uploadPane = (string)ob_get_clean();
$check(trim($uploadPane) === '', 'editor uploads need no language or slug fields before choosing a file');
ob_start();
do_action('media_placement_fields', $newContext, $pdo);
$review = (string)ob_get_clean();
$check(substr_count($review, 'name="ct_slug"') === 1 && str_contains($review, 'data-base="/de/media/"'),
    'one language-specific slug remains editable at image review');
$newMetadata = media_mutation_metadata($pdo, 'create', $newRow, ['media_extension'=>[
    'content-translation'=>['media_alias_locale'=>'de','media_alias_custom'=>'1','media_alias_slug'=>'draft-only'],
    'processor'=>['convert'=>'1'],
]], $newContext);
$check($newMetadata['content_translation']['profile']['metadata_source_locale'] === 'de'
    && !isset($newMetadata['content_translation']['alias']) && $newMetadata['extension_input']['processor']['convert']==='1',
    'even a stale editor upload cannot write a global alias or discard other plugin controls');
$rejected = false;
try { media_mutation_metadata($pdo, 'update', $newRow, [], $newContext); } catch (RuntimeException) { $rejected=true; }
$check($rejected, 'editor placements cannot mutate the shared media row');
if (function_exists('media_picker_metadata_revision')) {
    $pdo->beginTransaction();
    $revision = media_picker_metadata_revision($pdo, $row, $newContext, 7, 'admin');
    $input = apply_filters('media_picker_metadata_input', [], ['title'=>'Neuer Titel'], [], $row, $newContext, $pdo);
    $library = media_mutation_metadata($pdo, 'update', $row, $input, ['surface'=>'admin.media.detail','consumer'=>'media-list','content_locale'=>'de']);
    $translated = $library['content_translation']['translation'];
    $check($library['core_fields']['title'] === 'Asli' && $translated['title'] === 'Neuer Titel'
        && $translated['alt_mode'] === 'decorative' && $translated['caption'] === '' && $translated['credit'] === null,
        'explicit picker save keeps original text, decorative alt, empty caption and inherited credit');
    $pdo->exec("UPDATE ct_media_translations SET status='draft' WHERE media_id=1 AND locale='de'");
    $check(is_string($revision) && media_picker_metadata_revision($pdo, $row, $newContext, 7, 'admin', true) !== $revision,
        'translation state changes invalidate the picker revision');
    $rejected = false;
    try { apply_filters('media_picker_metadata_input', [], ['title'=>'Changed'], [], $row, $newContext, $pdo); }
    catch (MediaMetadataRejected $error) { $rejected = true; }
    $check($rejected, 'explicit picker save cannot publish an unseen translation draft');
    $pdo->rollBack();
}
$newContext = ['surface'=>'admin.media.detail','consumer'=>'media-list','content_locale'=>'de'];
ob_start();
do_action('media_admin_detail_before_fields', $newRow, media_filter_data($pdo, $newRow, $newContext, true), $newContext, $pdo);
do_action('media_admin_detail_after_fields', $newRow, media_filter_data($pdo, $newRow, $newContext, true), $newContext, $pdo);
$newMediaHtml = (string)ob_get_clean();
$check(str_contains($newMediaHtml, 'ct-media-translation-3-controls" hidden')
    && str_contains($newMediaHtml, 'name="media_extension[content-translation][metadata_source_locale]" value="en"')
    && str_contains($newMediaHtml, 'name="media_extension[content-translation][media_alias_custom]"')
    && str_contains($newMediaHtml, 'name="media_extension[content-translation][media_alias_slug]"')
    && str_contains($newMediaHtml, 'placeholder="campus-library" disabled'),
    'first contextual media edit keeps the source pane authoritative and custom URL slug disabled');
$newFields = [
    'profile_state' => ct_media_profile_state(null, []),
    'metadata_source_locale' => 'en',
    'translation_locale' => 'de', 'translation_state' => ct_media_translation_state(null),
    'title_set'=>'1', 'title'=>'Titel', 'translation_status'=>'published',
    'availability_policy' => 'all',
    'media_alias_locale' => 'de',
    'media_alias_state' => ct_media_alias_state(null),
];
$newMetadata = media_mutation_metadata($pdo, 'update', $newRow, ['media_extension' => ['content-translation' => $newFields]], $newContext);
$check(($newMetadata['content_translation']['profile']['metadata_source_locale'] ?? null) === 'en'
    && $newMetadata['core_fields']['title'] === 'Original'
    && $newMetadata['content_translation']['translation']['locale'] === 'de'
    && $newMetadata['content_translation']['translation']['title'] === 'Titel'
    && ($newMetadata['content_translation']['alias']['operation'] ?? null) === 'delete',
    'first translation on an unclassified existing image keeps the original language and metadata');

$check(ct_localized_media_state_exists($pdo), 'plugin state preflight detects localized media without running schema DDL');
$check(ct_media_is_available($pdo, 1, 'de'), 'all-locale profile is available');
$projected = media_filter_data($pdo, $row, ['content_locale' => 'de']);
$check($projected['title'] === 'Asli' && $projected['alt'] === '' && $projected['caption'] === '', 'published overlay preserves null fallback and explicit empty/decorative values');
$pdo->beginTransaction();
$localizedTitle = 'Bücher & Bilder "<test>"';
$pdo->prepare("UPDATE ct_media_translations SET title=? WHERE media_id=1 AND locale='de'")->execute([$localizedTitle]);
ob_start();
do_action('media_admin_detail_after_fields', $row, $projected, $newContext, $pdo);
$html = (string)ob_get_clean();
$pdo->rollBack();
preg_match('/<ct-media-detail hidden data-config="([^"]+)"/', $html, $matches);
$detail = json_decode(html_entity_decode($matches[1] ?? 'null', ENT_QUOTES, 'UTF-8'), true, 512, JSON_THROW_ON_ERROR);
$check(($detail['source'] ?? '') === 'id' && ($detail['locale'] ?? '') === 'de'
    && $detail['sourceValues'] === ['title'=>'Asli', 'alt'=>'Alt asli', 'caption'=>'Caption asli', 'credit'=>'Credit asli']
    && array_keys($detail['translations']) === ['de'] && $detail['translations']['de']['title'] === $localizedTitle
    && $detail['translations']['de']['alt_mode'] === 'decorative' && $detail['translations']['de']['caption'] === ''
    && !str_contains($html, '<test>'), 'a filtered library form receives only the selected translation with intact text and intentional empty values');
$pdo->exec("UPDATE ct_media_profiles SET availability_policy = 'selected'");
$pdo->exec("INSERT INTO ct_media_available_locales VALUES (1, 'id')");
$check(!ct_media_is_available($pdo, 1, 'de') && ct_media_is_available($pdo, 1, 'id'), 'selected availability is locale-specific');
$unavailable = media_filter_data($pdo, $row, ['content_locale' => 'de']);
$check($unavailable['alt'] === 'Alt asli'
    && $unavailable['extensions']['content_translation']['state'] === 'unavailable'
    && $unavailable['extensions']['content_translation']['state_label'] === 'Unavailable',
    'unavailable locale receives no metadata overlay and a localized diagnostic state');
$pdo->exec("UPDATE ct_media_available_locales SET locale = 'de'");
$pdo->exec("UPDATE ct_media_translations SET source_fingerprint = '" . str_repeat('0', 64) . "'");
$stale = media_filter_data($pdo, $row, ['content_locale' => 'de']);
$check($stale['alt'] === 'Alt asli' && $stale['extensions']['content_translation']['state'] === 'stale', 'stale published metadata falls back to the original with a stale diagnostic');
$pdo->prepare('UPDATE ct_media_translations SET source_fingerprint = ?')->execute([$fingerprint]);
$ready = media_filter_data($pdo, $row, ['content_locale' => 'de']);
$check($ready['extensions']['content_translation']['state'] === 'ready'
    && $ready['extensions']['content_translation']['locale_name'] === 'German (de)', 'current published metadata reports a named ready state');
$pdo->exec("UPDATE ct_media_translations SET status = 'draft'");
$check(media_filter_data($pdo, $row, ['content_locale' => 'de'])['extensions']['content_translation']['state'] === 'draft', 'draft metadata has a distinct picker diagnostic');
$pdo->exec("UPDATE ct_media_translations SET status = 'published'");

$post = ['id' => 8, 'thumbnail_media_id' => 1, 'thumbnail' => '/legacy.jpg', 'youtube' => 'https://youtu.be/abcdefghijk'];
$source = media_filter_data($pdo, $row, ['content_locale' => 'de']);
$pdo->prepare("INSERT INTO ct_post_featured_media VALUES (8, 'de', 'featured', 'none', NULL, NULL, NULL, ?, 1, NULL, NULL)")->execute([ct_featured_source_fingerprint($post)]);
$check(apply_filters('featured_media', $source, $post, ['content_locale' => 'de'], $pdo) === null, 'none mode suppresses featured media');
$pdo->exec("UPDATE ct_post_featured_media SET mode = 'inherit'");
$check(apply_filters('featured_media', $source, $post, ['content_locale' => 'de'], $pdo)['id'] === 1, 'inherit mode preserves Core featured media');
if (function_exists('media_legacy_thumbnail_id')) {
    $pdo->beginTransaction();
    $pdo->exec("UPDATE media SET url='/static/img/one.png' WHERE id=1");
    $legacy = ['id'=>8, 'thumbnail'=>'https://example.test/static/img/one.png', 'thumbnail_media_id'=>null];
    $candidate = ct_featured_candidate_from_input($pdo, ['featured_mode'=>'inherit', 'featured_recovered_id'=>'1',
        'featured_title_override_enabled'=>'1', 'featured_title_override'=>'Titel'], 'de', $legacy, 'draft');
    $recovered = ct_inherited_thumbnail_id($pdo, $legacy, $candidate, null, 7);
    ct_sync_media_usages($pdo, 8, 'de', '', $recovered, $candidate, 7);
    $previous = ct_featured_selection($pdo, 8, 'de');
    $translated = media_resolve_featured($pdo, $legacy, ['surface'=>'frontend.single', 'content_locale'=>'de']);
    $check($recovered === 1 && $previous['mode'] === 'inherit' && $previous['media_id'] === null
        && ct_inherited_thumbnail_id($pdo, $legacy, [], $previous, 7) === 1
        && $translated['title'] === 'Titel' && $translated['id'] === 1,
        'localized metadata on a URL-only cover survives subsequent saves without replacing the source selection');
    $legacy['thumbnail'] = '/static/img/other.png';
    $stale = false;
    try { ct_inherited_thumbnail_id($pdo, $legacy, $candidate, $previous, 7); }
    catch (RuntimeException $e) { $stale = $e->getCode() === 409; }
    $check($stale && media_resolve_featured($pdo, $legacy, ['surface'=>'frontend.single', 'content_locale'=>'de'])['id'] === null,
        'a changed source cannot receive metadata from the previous inherited file');
    $pdo->rollBack();
}
$pdo->exec("UPDATE ct_media_available_locales SET locale = 'id'");
$check(apply_filters('featured_media', $source, $post, ['content_locale' => 'de'], $pdo) === null, 'inherit mode enforces target-locale availability');
$pdo->exec("UPDATE ct_media_available_locales SET locale = 'de'");
$pdo->exec("UPDATE ct_post_featured_media SET mode = 'media', media_id = 1, alt_override = '', caption_override = 'Use-site'");
$selected = apply_filters('featured_media', null, $post, ['content_locale' => 'de'], $pdo);
$check($selected['id'] === 1 && $selected['alt'] === '' && $selected['caption'] === 'Use-site', 'media mode applies nullable use-site overrides');
$check(apply_filters('featured_media', $source, $post, ['content_locale' => 'id'], $pdo) === $source, 'the actual post source locale bypasses localized featured selections');
$pdo->exec("UPDATE media SET visibility = 'private', storage_disk = 'private', access_scope = 'editorial'");
$check(apply_filters('featured_media', null, $post, ['content_locale' => 'de'], $pdo) === null, 'private selected media is rejected at runtime');
$pdo->exec("UPDATE media SET visibility = 'public', storage_disk = 'public', access_scope = 'public', is_deleted = 1");
$check(apply_filters('featured_media', null, $post, ['content_locale' => 'de'], $pdo) === null, 'trashed selected media is rejected at runtime');

$selection = ct_featured_selection($pdo, 8, 'de');
$state = ct_translation_editor_state(['id' => 2, 'title' => 'Text'], $selection);
$changed = $selection;
$changed['caption_override'] = 'Other';
$check($state !== ct_translation_editor_state(['id' => 2, 'title' => 'Text'], $changed), 'featured selection participates in optimistic editor state');
$pdo->exec("UPDATE media SET is_deleted = 0");
$pdo->exec("INSERT INTO posts (id,is_deleted) VALUES (8, 0)");
$pdo->exec("INSERT INTO post_translations (post_id,locale,status) VALUES (8, 'de', 'published')");
$blocked = false;
try {
    do_action('resource_lifecycle_before_mutation', ['resource' => 'media', 'operation' => 'purge', 'items' => [['id' => 1]]], new ResourceLifecycleDatabase($pdo));
} catch (RuntimeException $error) {
    $blocked = str_contains($error->getMessage(), 'published localized representation');
}
$check($blocked, 'purge is blocked while published localized content actively selects media');
$beforeTrash = ct_media_profile($pdo, 1);
do_action('resource_lifecycle_before_mutation', ['resource' => 'media', 'operation' => 'trash', 'items' => [['id' => 1]]], new ResourceLifecycleDatabase($pdo));
do_action('resource_lifecycle_before_mutation', ['resource' => 'media', 'operation' => 'restore', 'items' => [['id' => 1]]], new ResourceLifecycleDatabase($pdo));
$check(ct_media_profile($pdo, 1) === $beforeTrash, 'trash retains and restore resumes localized media state');

$row = media_load_live($pdo, 1);
$profile = ct_media_profile($pdo, 1);
$available = ct_media_available_locales($pdo, 1);
$translation = ct_media_translation($pdo, 1, 'de');
$fields = [
    'metadata_source_locale' => 'en', 'availability_policy' => 'selected', 'available_locales' => ['de'],
    'profile_state' => ct_media_profile_state($profile, $available), 'translation_locale' => 'de',
    'translation_state' => ct_media_translation_state($translation), 'translation_operation' => 'save',
    'alt_mode' => 'decorative', 'translation_status' => 'draft',
];
$GLOBALS['ct_test_grants'] = [];
$pdo->beginTransaction();
$metadata = media_mutation_metadata($pdo, 'update', $row, ['media_extension' => ['content-translation' => $fields]], ['content_locale' => 'de']);
$pdo->rollBack();
$grantLocales = array_column($GLOBALS['ct_test_grants'], 0);
$check(in_array('id', $grantLocales, true) && in_array('en', $grantLocales, true) && in_array('de', $grantLocales, true)
    && array_filter($GLOBALS['ct_test_grants'], static fn(array $grant): bool => $grant[1]) !== [],
    'source reclassification reauthorizes old source, new source, and target locale under transaction locks');

$pdo->exec("INSERT INTO media VALUES (2, '/media/two.jpg', 'two.jpg', 'image/jpeg', 'jpg', 1, 10, 10, 'Deutsch', 'Alt', '', '', NULL, NULL, 'public', 'public', 'two.png', 'public', 1, 1, 0)");
$newRow = media_load_live($pdo, 2);
$GLOBALS['ct_test_grants'] = [];
$pdo->beginTransaction();
$contextualCreate = media_mutation_metadata($pdo, 'create', $newRow, [], [
    'surface' => 'admin.content.translation', 'content_locale' => 'de',
]);
$pdo->rollBack();
$contextualGrants = array_column($GLOBALS['ct_test_grants'], 0);
$check($contextualCreate['content_translation']['profile']['metadata_source_locale'] === 'de'
    && $contextualCreate['content_translation']['profile']['availability_policy'] === 'all'
    && $contextualGrants === ['de'],
    'contextual upload uses only the content locale and does not require an unrelated default-locale grant');

$pdo->prepare("INSERT INTO ct_media_profiles VALUES (2, 'de', 'all', ?, 7, 7, NULL, NULL)")->execute([ct_media_source_fingerprint($newRow)]);
$response = media_mutation_response($pdo, 'update', $newRow, ['surface' => 'admin.content.translation', 'content_locale' => 'id']);
$tokens = $response['extensions']['content_translation'] ?? [];
$check(preg_match('/^[a-f0-9]{64}$/', (string)($tokens['profile_state'] ?? '')) === 1
    && preg_match('/^[a-f0-9]{64}$/', (string)($tokens['translation_state'] ?? '')) === 1
    && ($response['media']['extensions']['content_translation']['state'] ?? null) === 'source_fallback',
    'mutation response returns refreshed profile and active translation tokens alongside refreshed media');

$aliasFields = [
    'media_alias_locale' => 'id', 'media_alias_custom' => '1', 'media_alias_slug' => 'perpustakaan-kampus',
    'media_alias_state' => ct_media_alias_state(null),
];
$pdo->beginTransaction();
$aliasMetadata = media_mutation_metadata($pdo, 'update', $newRow, ['media_extension' => ['content-translation' => $aliasFields]], [
    'surface' => 'admin.content.translation', 'content_locale' => 'id',
]);
$check(($aliasMetadata['core_fields']['title'] ?? null) === 'Deutsch'
    && ($aliasMetadata['core_fields']['alt'] ?? null) === 'Alt',
    'contextual target saves restore source metadata server-side rather than trusting browser fields');
do_action('resource_lifecycle_before_commit', [
    'resource' => 'media', 'operation' => 'update', 'actor_id' => 7,
    'metadata' => $aliasMetadata, 'items' => [['after' => $newRow]],
], new ResourceLifecycleDatabase($pdo));
$aliasProjection = media_filter_data($pdo, $newRow, ['content_locale' => 'id']);
$check((ct_media_alias($pdo, 2, 'id')['slug'] ?? '') === 'perpustakaan-kampus'
    && $aliasProjection['url'] === '/id/media/perpustakaan-kampus/'
    && ($aliasProjection['extensions']['content_translation']['permalink'] ?? '') === $aliasProjection['url'],
    'localized media alias keeps one media identity while projecting a language-specific URL');
$aliasMetadata['content_translation']['alias']['slug'] = 'reading-room';
do_action('resource_lifecycle_before_commit', [
    'resource'=>'media', 'operation'=>'update', 'actor_id'=>7,
    'metadata'=>$aliasMetadata, 'items'=>[['after'=>$newRow]],
], new ResourceLifecycleDatabase($pdo));
$check(ct_media_url_owner($pdo,'id','perpustakaan-kampus')===2 && ct_media_url_owner($pdo,'id','reading-room')===2,
    'renaming the preferred URL retains the previous public alias');
$thumbnailContext = ['field'=>'featured', 'surface'=>'admin.content.editor', 'consumer'=>'post', 'selection_mode'=>'review', 'content_locale'=>'id'];
$thumbnail = media_filter_data($pdo, $newRow, $thumbnailContext);
$otherLanguage = media_filter_data($pdo, $newRow, array_replace($thumbnailContext, ['content_locale'=>'en']));
$check($thumbnail['url'] === $newRow['url']
    && ($thumbnail['extensions']['content_translation']['slug'] ?? '') === 'reading-room'
    && ($thumbnail['extensions']['content_translation']['permalink'] ?? '') === '/id/media/reading-room/'
    && !isset($otherLanguage['extensions']['content_translation']['slug']),
    'source thumbnail review exposes the current language permalink separately from the storage URL');
$inlineContext = ['field'=>'content', 'surface'=>'admin.content.translation', 'consumer'=>'post', 'selection_mode'=>'review', 'content_locale'=>'id'];
$check(apply_filters('media_placement_path_id', null, '/id/media/perpustakaan-kampus/', $inlineContext, $pdo) === 2
    && apply_filters('media_placement_path_id', null, '/de/media/perpustakaan-kampus/', $inlineContext, $pdo) === null
    && apply_filters('media_placement_path_id', null, '/id/media/unknown/', $inlineContext, $pdo) === null,
    'a legacy image can recover its original media identity only from an exact alias in the active content language');
$place = static fn(string $slug, string $letter): string => '<img src="/id/media/reading-room/" title="Book" alt="'. $letter .'" data-media-id="2" data-media-usage="'.str_repeat($letter,32).'" data-media-slug="'.$slug.'">';
$first = $place('books','a') . $place('journals','b');
$second = $place('research','a');
ct_sync_media_usages($pdo,8,'id',$first,2,['slug'=>'campus','alt'=>'','title'=>'Cover'],7);
ct_sync_media_usages($pdo,9,'id',$second,0,[],7);
$projected=ct_project_inline_urls($pdo,8,'id',$first);
$check(str_contains($projected,'src="/id/media/books/"') && str_contains($projected,'src="/id/media/journals/"')
    && str_contains(ct_project_inline_urls($pdo,9,'id',$second),'src="/id/media/research/"')
    && ct_project_inline_urls($pdo,9,'id',$first)===$first && ct_project_inline_urls($pdo,8,'de',$first)===$first,
    'two placements and a second post share one image without cross-post or cross-language leakage');
$cover=media_resolve_featured($pdo,['id'=>8,'thumbnail_media_id'=>2],['surface'=>'frontend.single','content_locale'=>'id']);
$check($cover['url']==='/id/media/campus/' && $cover['title']==='Cover' && $cover['alt']==='' && ct_media_alias($pdo,2,'id')['slug']==='reading-room',
    'featured override preserves decorative alt and passes Core URL re-validation without changing defaults');
$collision=false;
try { ct_reserve_media_url($pdo,1,'id','books'); } catch (InvalidArgumentException) { $collision=true; }
$check($collision && ct_media_url_owner($pdo,'id','books')===2, 'another image cannot take over an existing URL');
$GLOBALS['ct_denied_permission']='core.media.update';
$denied = false;
try { ct_sync_media_usages($pdo,10,'id',$place('reserved','c'),0,[],7); } catch (InvalidArgumentException) { $denied=true; }
unset($GLOBALS['ct_denied_permission']);
$check($denied && ct_media_url_owner($pdo,'id','reserved')===0, 'a reader cannot create a permanent media URL');
$denied = false;
try { ct_sync_media_usages($pdo,10,'id',str_replace('media-id="2"','media-id="3"',$place('swapped','c')),0,[],7); } catch (InvalidArgumentException) { $denied=true; }
$check($denied && ct_media_url_owner($pdo,'id','swapped')===0, 'a forged ID cannot authorize a placement for another image');
$pdo->exec("UPDATE media SET visibility='private' WHERE id=2");
$denied = false;
try { ct_sync_media_usages($pdo,10,'id',$place('private','c'),0,[],7); } catch (InvalidArgumentException) { $denied=true; }
$pdo->exec("UPDATE media SET visibility='public' WHERE id=2");
$check($denied && ct_media_url_owner($pdo,'id','private')===0, 'private media is rejected inside the transaction');
$pdo->exec("INSERT INTO post_translations (post_id,locale,status) VALUES (8, 'id', 'published')");
$blocked = false;
try {
    do_action('resource_lifecycle_before_mutation', ['resource'=>'media','operation'=>'purge','items'=>[['id'=>2]]], new ResourceLifecycleDatabase($pdo));
} catch (RuntimeException $error) { $blocked = str_contains($error->getMessage(),'published content'); }
$check($blocked, 'published inline placements protect against permanent purge');
ct_sync_media_usages($pdo,8,'id','',0,[],7);
$check(ct_project_inline_urls($pdo,8,'id',$first)===$first && ct_media_url_owner($pdo,'id','books')===2,
    'removing a placement drops the index entry but preserves links');
$pdo->rollBack();
$check(ct_media_url_owner($pdo,'id','books')===0, 'a failed content transaction leaves no alias behind');

$unmanagedAliasRejected = false;
try {
    ct_media_mutation_payload($pdo, $aliasFields, [], array_replace($newRow, ['storage_path' => 'missing.png']), [
        'profile' => ct_media_profile($pdo, 2), 'available_locales' => [], 'translations' => [], 'aliases' => [],
    ]);
} catch (InvalidArgumentException $error) {
    $unmanagedAliasRejected = str_contains($error->getMessage(), 'locally managed public image');
}
$check($unmanagedAliasRejected, 'media aliases reject external, missing, or otherwise unmanaged public images');
$unavailableAliasRejected = false;
try {
    ct_media_mutation_payload($pdo, $aliasFields, [], $newRow, [
        'profile' => array_replace(ct_media_profile($pdo, 2), ['availability_policy' => 'selected']),
        'available_locales' => [], 'translations' => [], 'aliases' => [],
    ]);
} catch (InvalidArgumentException $error) {
    $unavailableAliasRejected = str_contains($error->getMessage(), 'available in that language');
}
$check($unavailableAliasRejected, 'new media aliases require effective availability in their language');
$legacyExternal = array_replace($newRow, ['url' => 'https://cdn.example/image.png', 'storage_path' => 'missing.png']);
$check(ct_media_legacy_alias_redirect_url($legacyExternal) === 'https://cdn.example/image.png'
    && ct_media_legacy_alias_redirect_url(array_replace($legacyExternal, ['url' => '/static/img/missing.png'])) === null,
    'legacy compatibility redirects only absolute public HTTP media and never unresolved local paths');

$standaloneResponse = media_mutation_response($pdo, 'update', $newRow, ['surface' => 'admin.media.detail'], [], [
    'content_translation' => ['translation' => ['locale' => 'id']],
]);
$check(($standaloneResponse['extensions']['content_translation']['translation_locale'] ?? null) === 'id'
    && preg_match('/^[a-f0-9]{64}$/', (string)($standaloneResponse['extensions']['content_translation']['translation_state'] ?? '')) === 1,
    'standalone metadata saves refresh the submitted translation locale token');

$deleteAndAlias = $aliasFields + [
    'translation_locale' => 'id', 'translation_state' => ct_media_translation_state(null),
    'translation_operation' => 'delete',
];
$deletePayload = ct_media_mutation_payload($pdo, $deleteAndAlias, [], $newRow, [
    'profile' => ct_media_profile($pdo, 2), 'available_locales' => [], 'translations' => [], 'aliases' => [],
]);
$check(($deletePayload['translation']['operation'] ?? '') === 'delete' && isset($deletePayload['alias']),
    'translation deletion does not discard a media alias mutation from the same form');

$staleProfile = $fields;
$staleProfile['profile_state'] = str_repeat('0', 64);
$pdo->beginTransaction();
$staleProfileRejected = false;
try {
    media_mutation_metadata($pdo, 'update', $row, ['media_extension' => ['content-translation' => $staleProfile]], ['content_locale' => 'de']);
} catch (RuntimeException $error) {
    $staleProfileRejected = str_contains($error->getMessage(), 'profile was changed');
}
$pdo->rollBack();
$check($staleProfileRejected, 'stale media profile and availability submissions are rejected');

$staleTranslation = $fields;
$staleTranslation['translation_state'] = str_repeat('0', 64);
$pdo->beginTransaction();
$staleTranslationRejected = false;
try {
    media_mutation_metadata($pdo, 'update', $row, ['media_extension' => ['content-translation' => $staleTranslation]], ['content_locale' => 'de']);
} catch (RuntimeException $error) {
    $staleTranslationRejected = str_contains($error->getMessage(), 'translation was changed');
}
$pdo->rollBack();
$check($staleTranslationRejected, 'stale media translation submissions are rejected');

$conflict = $fields;
$conflict['metadata_source_locale'] = 'de';
$conflict['translation_locale'] = 'en';
$conflict['translation_state'] = ct_media_translation_state(null);
$pdo->beginTransaction();
$sourceConflictRejected = false;
try {
    media_mutation_metadata($pdo, 'update', $row, ['media_extension' => ['content-translation' => $conflict]], ['content_locale' => 'en']);
} catch (RuntimeException $error) {
    $sourceConflictRejected = str_contains($error->getMessage(), 'already has a media translation');
}
$pdo->rollBack();
$check($sourceConflictRejected, 'a locale with an existing translation cannot become the metadata source');

$pdo->exec("UPDATE ct_media_profiles SET metadata_source_locale = 'de'");
$check(media_filter_data($pdo, $row, ['content_locale' => 'de'])['alt'] === 'Alt asli', 'the current metadata source locale never overlays its translation row');
$pdo->exec("UPDATE ct_media_profiles SET metadata_source_locale = 'id'");
$deleteFields = ['translation_locale' => 'de', 'translation_state' => ct_media_translation_state($translation), 'translation_operation' => 'delete'];
$pdo->beginTransaction();
$deleteMetadata = media_mutation_metadata($pdo, 'update', $row, ['media_extension' => ['content-translation' => $deleteFields]], ['content_locale' => 'de']);
do_action('resource_lifecycle_before_commit', [
    'resource' => 'media', 'operation' => 'update', 'actor_id' => 7,
    'metadata' => $deleteMetadata, 'items' => [['after' => $row]],
], new ResourceLifecycleDatabase($pdo));
$deletedInsideTransaction = ct_media_translation($pdo, 1, 'de') === null && media_load_live($pdo, 1) !== null;
$pdo->rollBack();
$check($deletedInsideTransaction, 'translation delete runs in the Core transaction without deleting Core media metadata');
$pdo->exec('UPDATE posts SET is_deleted = 1 WHERE id = 8');
$pdo->prepare("INSERT INTO ct_post_featured_media VALUES (9, 'de', 'featured', 'media', NULL, NULL, NULL, ?, 1, NULL, NULL)")->execute([str_repeat('0', 64)]);
$pdo->beginTransaction();
do_action('resource_lifecycle_before_mutation', ['resource' => 'media', 'operation' => 'purge', 'items' => [['id' => 1]]], new ResourceLifecycleDatabase($pdo));
$nullSelection = $pdo->query("SELECT 1 FROM ct_post_featured_media WHERE mode = 'media' AND media_id IS NULL LIMIT 1")->fetchColumn();
$trashedSelectionCleaned = ct_featured_selection($pdo, 8, 'de') === null && ct_media_profile($pdo, 1) === null && !$nullSelection;
$pdo->rollBack();
$check($trashedSelectionCleaned, 'purge removes a trashed post selection even when its translation remains published');

if ($failures !== []) {
    fwrite(STDERR, implode('; ', $failures) . PHP_EOL);
    exit(1);
}
echo "Localized media runtime passed ({$checks} checks).\n";
