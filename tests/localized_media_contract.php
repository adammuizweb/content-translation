<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$files = [
    'plugin' => (string)file_get_contents($root . '/plugin.php'),
    'helpers' => (string)file_get_contents($root . '/includes/helpers.php'),
    'media' => (string)file_get_contents($root . '/includes/media.php'),
    'detail' => (string)file_get_contents($root . '/includes/media-detail.php'),
    'detail_js' => (string)file_get_contents($root . '/assets/media-detail.js'),
    'frontend' => (string)file_get_contents($root . '/includes/frontend.php'),
    'admin' => (string)file_get_contents($root . '/includes/admin.php'),
    'editor' => (string)file_get_contents($root . '/admin/edit.php'),
    'theme_editor' => (string)file_get_contents($root . '/admin/theme-section-edit.php'),
    'save' => (string)file_get_contents($root . '/admin/api/save.php'),
    'delete' => (string)file_get_contents($root . '/admin/api/delete.php'),
    'migration' => (string)file_get_contents($root . '/migrations/0004-localized-media.php'),
    'alias_migration' => (string)file_get_contents($root . '/migrations/0005-localized-media-aliases.php'),
    'docs' => (string)file_get_contents($root . '/docs/localized-media.md'),
];
$core = getenv('CORE_ROOT') ?: getenv('JY_ROOT');
if ($core === false || $core === '') {
    $consumerRoot = dirname($root, 2);
    if (is_file($consumerRoot . '/cfg/helpers/media_helpers.php')) {
        $core = $consumerRoot;
    } else {
        $candidate = $root;
        $core = '';
        for ($depth = 0; $depth < 6; $depth++) {
            $candidate = dirname($candidate);
            if (is_file($candidate . '/jyavani.lan/cfg/helpers/media_helpers.php')) {
                $core = $candidate . '/jyavani.lan';
                break;
            }
        }
    }
}
if ($core === '') throw new RuntimeException('Compatible Core test root not found.');
$failures = [];
$checks = 0;
$check = static function (bool $condition, string $message) use (&$failures, &$checks): void {
    $checks++;
    echo ($condition ? 'PASS' : 'FAIL') . ' ' . $message . PHP_EOL;
    if (!$condition) $failures[] = $message;
};

foreach (['ct_media_profiles', 'ct_media_available_locales', 'ct_media_translations', 'ct_post_featured_media', 'ct_media_aliases'] as $table) {
    $migrationSource = $table === 'ct_media_aliases' ? $files['alias_migration'] : $files['migration'];
    $check(str_contains($migrationSource, 'CREATE TABLE IF NOT EXISTS ' . $table)
        && str_contains($files['helpers'], 'ct_ensure_media_schema'), $table . ' has append-only migration and runtime schema coverage');
}
$check(str_contains($files['migration'], "ENUM('inherit','text','decorative')")
    && str_contains($files['migration'], "ENUM('all','selected')")
    && str_contains($files['media'], "Selected availability requires at least one locale"),
    'schema and validation preserve explicit alt and availability states');
$migrationNames = array_map('basename', glob($root . '/migrations/*') ?: []);
sort($migrationNames);
$check($migrationNames === ['0001-post-workflows.sql', '0002-migrate-authored-posts.php', '0003-locale-edit-grants.php', '0004-localized-media.php', '0005-localized-media-aliases.php', '0006-post-translation-datetimes.php', '0007-contextual-media.php']
    && str_contains($files['migration'], 'return static function (PDO $pdo): void'),
    'localized media is appended as canonical migration 0004 without replacing migration history');
$check(str_contains($files['media'], 'ct_media_alias_slug')
    && str_contains($files['media'], 'ct_media_alias_state')
    && str_contains($files['media'], 'media_alias_slug')
    && str_contains($files['helpers'], "'media_aliases'")
    && str_contains($files['plugin'], "'ct_media_aliases'"),
    'localized URL aliases are optimistic plugin-owned state covered by export and uninstall');
$check(str_contains($files['plugin'], "register_frontend_route('media'")
    && str_contains($files['plugin'], 'ct_media_is_available')
    && str_contains($files['plugin'], 'media_serve_public_file($row)')
    && str_contains($files['plugin'], "'methods' => ['GET', 'HEAD']")
    && str_contains($files['plugin'], 'ct_media_legacy_alias_redirect_url($row)')
    && str_contains($files['frontend'], "str_starts_with(\$rest, 'media/')")
    && str_contains($files['media'], 'ct_media_alias_url')
    && str_contains($files['media'], 'media_public_file_descriptor($row)'),
    'localized media aliases serve managed files with HTTP 200 while preserving legacy external redirects');
$check(str_contains($files['media'], "add_action('media_admin_upload_fields'")
    && str_contains($files['media'], "add_action('media_admin_detail_before_fields'")
    && str_contains($files['detail'], "add_action('media_admin_detail_after_fields'"),
    'one generic upload hook and both detail hooks cover full and modal Core surfaces');
$check(str_contains($files['media'], "add_filter('media_mutation_metadata'")
    && str_contains($files['media'], "add_action('resource_lifecycle_before_commit'")
    && !str_contains($files['media'], "add_action('resource_lifecycle_committed'"),
    'media writes validate and persist before commit rather than from observers');
$check(str_contains($files['media'], "user_can(\$pdo, \$actorId, \$permission")
    && str_contains($files['media'], "\$actorId !== (int)(\$payload['actor_id']")
    && str_contains($files['helpers'], 'authorization_lock_actor_permissions'),
    'media and translation mutations reauthorize and bind attribution while Core locks are held');
$check(str_contains($files['media'], 'ct_lock_media_extension_state')
    && str_contains($files['media'], 'ct_media_profile_state')
    && str_contains($files['media'], 'ct_media_translation_state')
    && substr_count($files['media'], 'FOR UPDATE') >= 2,
    'profile, availability, and target translations use locked optimistic state');
$check(str_contains($files['media'], 'old_source_locale')
    && str_contains($files['media'], 'already has a media translation')
    && str_contains($files['media'], "metadata_source_locale'], \$locale"),
    'source locale reclassification requires old/new state and source-locale overlays are excluded');
$check(str_contains($files['media'], "add_filter('media_data'")
    && str_contains($files['media'], "status'] !== 'published'")
    && str_contains($files['media'], 'source_fingerprint')
    && str_contains($files['media'], "'decorative' => ''"),
    'runtime overlays only current published metadata and preserves decorative empty alt');
$check(str_contains($files['media'], "'source_fallback'")
    && str_contains($files['media'], "'draft' => __('Draft metadata')")
    && str_contains($files['media'], "'stale' => __('Stale metadata')")
    && str_contains($files['media'], "'unavailable' => __('Unavailable')")
    && str_contains($files['media'], "'state_label' =>"),
    'picker media data exposes all localized, user-facing diagnostic states');
$check(str_contains($files['media'], "add_filter('media_admin_list_badges'")
    && str_contains($files['media'], "['label' => \$label, 'tone' => \$state]"),
    'contextual picker cards expose localized metadata readiness as a visible badge');
$check(str_contains($files['media'], "add_filter('media_admin_list_rows'")
    && str_contains($files['media'], 'ct_prime_media_list_cache')
    && str_contains($files['media'], 'media_id IN ({$placeholders})'),
    'contextual media galleries batch localized metadata instead of querying per card');
$check(str_contains($files['media'], "add_filter('media_admin_list_context'")
    && str_contains($files['media'], "add_action('media_admin_list_filters'")
    && str_contains($files['media'], 'name="media_content_locale"')
    && str_contains($files['media'], "\$surface === 'admin.media.list'")
    && str_contains($files['media'], "\$surface === 'admin.media.detail'")
    && str_contains($files['media'], "=== 'media-list'"),
    'full Media List selects one locale projection and carries it into contextual details');
$check(str_contains($files['media'], "add_filter('featured_media'")
    && str_contains($files['media'], 'media_load_live') && str_contains($files['media'], 'media_client_url')
    && str_contains($files['media'], "mode'] === 'none'")
    && str_contains($files['media'], '$locale === $sourceLocale'),
    'localized featured inherit/media/none resolution uses Core live and public helpers');
$check(str_contains($files['editor'], 'media_picker_query')
    && str_contains($files['editor'], "'content_locale' => \$locale")
    && substr_count($files['editor'], "'selection_mode' => 'review'") >= 2
    && str_contains($files['editor'], 'ct_render_media_usage_editor($locale, $featuredSelection)')
    && str_contains($files['editor'], 'YouTube remains the first display-image source'),
    'post/page editor sends explicit picker context, supports nullable overrides, and states YouTube precedence');
$check(str_contains($files['editor'], "\$post['type'] === 'page' ? 'page' : 'post'")
    && str_contains($files['editor'], 'media.extensions?.content_translation?.available')
    && str_contains($files['editor'], 'request.defaults.pickMedia(request)')
    && str_contains($files['editor'], 'This media is not available for the content language.'),
    'picker validates page/post consumers and immediately consumes locale availability diagnostics');
$check(str_contains($files['editor'], 'media_resolve_featured')
    && str_contains($files['editor'], "'content_locale' => \$sourceLocale")
    && str_contains($files['editor'], 'media_post_display_url')
    && str_contains($files['editor'], '<?php if ($featuredUrl): ?>')
    && str_contains($files['editor'], 'renderFeaturedPreview')
    && str_contains($files['editor'], 'emptyFeaturedLabel')
    && str_contains($files['editor'], 'if (image) image.remove()')
    && !str_contains($files['editor'], "image.removeAttribute('src')"),
    'translation editor replaces an absent inherited or selected image with a placeholder instead of an empty image URL');
$check(str_contains($files['editor'], "['slug_pattern'] = '[a-zA-Z0-9_\\/\\-]*'")
    && str_contains($files['theme_editor'], 'pattern="[a-zA-Z0-9_\\/\\-]*"')
    && !str_contains($files['editor'] . $files['theme_editor'], 'pattern="[a-zA-Z0-9_\\-/]*"'),
    'translation slug patterns remain valid under browser RegExp v semantics');
$check(str_contains($files['editor'], '/admin/modal_img/index.php?embedded=1')
    && str_contains((string)file_get_contents($root . '/plugin.json'), '"content-editor"')
    && !str_contains($files['editor'], '/static/js/add/media-selector.js')
    && str_contains($files['editor'], 'content_editor_render_mount')
    && str_contains($files['editor'], "window.JyavaniEditor.mount('#ct-content-editor'")
    && str_contains($files['editor'], 'request.defaults.pickMedia(request)')
    && str_contains($files['editor'], '/admin/modal_file/index.php?embedded=1&tab=library')
    && str_contains($files['editor'], 'window.JyavaniEditor.mountForm(form,'),
    'translation editor delegates its scoped toolbar, media, files, and save snapshots to Core');
$check(!str_contains($files['editor'], 'new Quill(')
    && !str_contains($files['editor'], 'CodeMirror.fromTextArea')
    && !str_contains($files['editor'], 'complexPattern')
    && !str_contains($files['helpers'], 'ct_content_requires_codemirror'),
    'translation editor no longer duplicates Core engine or complex-HTML policy');
$check(str_contains($files['media'], 'information_schema.tables')
    && !str_contains($files['media'], "require dirname(__DIR__) . '/migrations/0004-localized-media.php'"),
    'normal localized-media requests probe schema without executing migration DDL');
$manifest = json_decode(file_get_contents($root . '/plugin.json'), true, 512, JSON_THROW_ON_ERROR);
$asset = 'static/plugins/content-translation/media-detail.js';
$check(in_array(['from'=>'assets/media-detail.js', 'to'=>$asset], $manifest['static']['copy'], true)
    && in_array('/'.$asset.'?v='.$manifest['version'], $manifest['assets']['js'], true)
    && !str_contains($files['detail_js'], 'mdlib-media-edit-form') && !str_contains($files['detail_js'], 'document.getElementById')
    && str_contains($files['media'], 'ct-media-metadata-slot')
    && str_contains($files['media'], "\$policy === 'all' ? ' disabled' : ''")
    && str_contains($files['media'], 'input.disabled=all')
    && str_contains($files['media'], 'input.checked=all||selected.has(input.value)'),
    'media details share one locale-switched metadata form and represent all-locale availability as checked disabled controls');
$check(str_contains($files['detail_js'], 'queueMicrotask(')
    && str_contains($files['detail_js'], 'guard?.register(form)')
    && str_contains($files['detail_js'], 'guard?.markSaved(null, null, form)'),
    'media translation initialization rebases the shared unsaved guard after all synchronous detail hooks');
$check(preg_match_all('~name="media_extension\[content-translation\]\[profile_state\]"[^\n]*data-unsaved-guard-ignore~', $files['media']) === 2
    && preg_match('~name="media_extension\[content-translation\]\[media_alias_state\]"[^\n]*data-unsaved-guard-ignore~', $files['media']) === 1
    && preg_match('~name="media_extension\[content-translation\]\[media_alias_slug\]"[^\n]*data-unsaved-guard-ignore~', $files['media']) === 0,
    'refreshed optimistic media tokens do not recreate a dirty form while editable metadata remains guarded');
$check(str_contains($files['media'], '-source-locale" name="media_extension[content-translation][metadata_source_locale]')
    && str_contains($files['detail_js'], "on(sourceSelect, 'change'")
    && str_contains($files['detail_js'], 'data.set(name, original[name])'),
    'changing the metadata source synchronizes the language pane without replacing original metadata with a translation draft');
$check(str_contains($files['media'], 'ct_media_translation_context')
    && substr_count($files['media'] . $files['detail'], "\$profile['metadata_source_locale'] ?? \$contextLocale ?? content_default_locale()") === 2
    && str_contains($files['media'], "\$fields['metadata_source_locale'] = \$contextLocale")
    && str_contains($files['media'], "foreach (['metadata_source_locale', 'availability_policy', 'available_locales', 'profile_state'] as \$key) unset"),
    'contextual media rendering and mutation agree on the initial source locale while updates cannot reclassify source or availability');
$check(str_contains($files['media'], 'pattern="[a-z0-9_\\-]*"')
    && !str_contains($files['media'], 'pattern="[a-z0-9_-]*"'),
    'media alias slug validation remains valid under browser RegExp v semantics');
$check(str_contains($files['media'], 'media_alias_custom')
    && str_contains($files['media'], 'Use custom image URL slug')
    && str_contains($files['media'], 'slug.disabled=!toggle.checked')
    && str_contains($files['media'], "\$customAlias ? ct_media_alias_slug")
    && str_contains($files['media'], "'operation' => \$slug === '' ? 'delete' : 'save'"),
    'media aliases require explicit custom-slug intent and fall back to the original image URL');
$check(str_contains($files['media'], "\$metadata['core_fields']")
    && str_contains($files['media'], "(string)(\$row[\$field] ?? '')"),
    'contextual target mutations preserve source metadata through a server-authoritative Core override');
$check(str_contains($files['media'], 'This pane is locked to the content language.')
    && str_contains($files['media'], 'One uploaded file can serve every language.')
    && str_contains($files['media'], 'ct_media_locale_label')
    && str_contains($files['media'], "if (\$contextLocale !== null)"),
    'contextual details lock and name the working language while standalone controls remain available');
$check(str_contains($files['media'], "add_filter('media_mutation_response'")
    && str_contains($files['media'], "'profile_state' => ct_media_profile_state")
    && str_contains($files['media'], "'translation_state' =>")
    && str_contains($files['detail_js'], "'jyavani:media:saved'") && str_contains($files['detail_js'], "'media:updated'"),
    'mutation responses and active contextual forms exchange refreshed optimistic tokens');
$check(str_contains($files['helpers'], 'ct_translation_editor_state($current, $currentFeatured)')
    && str_contains($files['helpers'], 'ct_save_featured_selection')
    && strpos($files['helpers'], 'ct_save_featured_selection') < strpos($files['helpers'], 'if ($ownsTransaction) $pdo->commit()', strpos($files['helpers'], 'function ct_save_translation_locked')),
    'translation text and featured selection use combined optimistic state in one transaction');
$check(str_contains($files['helpers'], 'DELETE FROM ct_post_featured_media WHERE post_id = ? AND locale = ?')
    && str_contains($files['media'], "operation'] ?? '') !== 'purge'")
    && str_contains($files['media'], "pt.status = 'published'"),
    'translation deletion and media purge cleanup are transactional and published use blocks purge');
$check(str_contains($files['media'], 'p.is_deleted = 0')
    && str_contains($files['media'], "mode = 'media' AND media_id IS NULL")
    && str_contains($files['media'], "translation']['operation'] ?? 'save') === 'delete'"),
    'purge removes deleted-post and null media selections and detail saves support translation deletion');
$check(str_contains($files['admin'], 'localized media state could not be verified')
    && str_contains($files['helpers'], "'version' => 8")
    && str_contains($files['helpers'], "'media_profiles'")
    && str_contains($files['plugin'], "'ct_media_profiles'"),
    'default-locale preflight fails closed and export v8/uninstall cover all media state');
$check(str_contains($files['plugin'], 'ct_localized_media_state_exists')
    && str_contains($files['plugin'], 'Content Translation state could not be verified.')
    && !str_contains($files['plugin'], 'ct_ensure_media_schema($pdo)'),
    'plugin disable/delete preflight blocks media state, fails closed, and performs no DDL');
$check(str_contains($files['docs'], 'independent of the site default language')
    && str_contains($files['docs'], 'No importer is provided')
    && str_contains($files['docs'], 'Jyavani Core 2.3.140')
    && str_contains($files['docs'], 'scoped Quill/CodeMirror mount API'),
    'documentation records source-language independence, export scope, and released Core requirement');
$check(str_contains($files['media'], 'function ct_localized_media_supported')
    && str_contains($files['media'], 'if (ct_localized_media_supported())')
    && str_contains($files['editor'], '$localizedMediaSupported'),
    'localized media integration gates hook registration and editor columns behind the Core contract');
$defaultTemplates = '';
$corePublic = is_dir($core . '/public_html/views/themes/default/main') ? $core . '/public_html' : $core . '/public';
foreach (glob($corePublic . '/views/themes/default/main/**/*.php') ?: [] as $template) $defaultTemplates .= (string)file_get_contents($template);
$defaultTemplates .= (string)file_get_contents($corePublic . '/views/themes/default/main/homepage.php');
$coreMedia = (string)file_get_contents($core . '/cfg/helpers/media_helpers.php');
$check(str_contains($coreMedia, 'media_post_image_alt') && str_contains($coreMedia, 'media_post_image_caption')
    && str_contains($defaultTemplates, 'media_post_image_alt') && str_contains($defaultTemplates, 'media_post_image_caption'),
    'hardened Core default surfaces consume localized featured alt and caption helpers');

if ($failures !== []) {
    fwrite(STDERR, implode('; ', $failures) . PHP_EOL);
    exit(1);
}
echo "Localized media contract passed ({$checks} checks).\n";
