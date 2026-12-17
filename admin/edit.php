<?php
declare(strict_types=1);

// Content Translation — translation editor

if (!function_exists('h')) {
    function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
}

$pdo = $GLOBALS['pdo'] ?? null;
if (!$pdo) { echo '<p>Database not available.</p>'; return; }

ct_ensure_schema($pdo);

$base = defined('ADMIN_BASE_PATH') ? ADMIN_BASE_PATH : '/adiwira';
$overviewUrl = $base . '/?page=admin/tools/content-translation';
$returnUrl = function_exists('adiwira_safe_return_to')
    ? adiwira_safe_return_to($_GET['return_to'] ?? null, $overviewUrl)
    : $overviewUrl;
$saveUrl = $base . '/?page=admin/tools/content-translation/api/save&action=api';
$deleteUrl = $base . '/?page=admin/tools/content-translation/api/delete&action=api';

$postId = (int)($_GET['post_id'] ?? 0);
$locale = trim((string)($_GET['locale'] ?? ''));

if ($postId <= 0 || $locale === '') {
    echo '<p>' . __('Missing post_id or locale.') . '</p>';
    return;
}

$localizedMediaSupported = function_exists('ct_localized_media_supported') && ct_localized_media_supported();
$mediaColumns = $localizedMediaSupported ? ', thumbnail_media_id, thumbnail, youtube' : '';
$stmt = $pdo->prepare("SELECT id, type, title, slug, content, meta, status, publish_at_utc, created_by, created_at, updated_at{$mediaColumns} FROM posts WHERE id = ? AND is_deleted = 0 LIMIT 1");
$stmt->execute([$postId]);
$post = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$post || !ct_user_can_view_post_representation($pdo, $post)) {
    echo '<p>' . __('Post not found.') . ' <a href="' . h($overviewUrl) . '">' . __('Back') . '</a></p>';
    return;
}

$locales = ct_content_locales($pdo);
if (!in_array($locale, $locales, true)) {
    echo '<p>' . __('Locale not available for this source post.') . ' <a href="' . h($overviewUrl) . '">' . __('Back') . '</a></p>';
    return;
}

$sourceLocale = ct_post_source_locale($pdo, $post);
$isSource = $locale === $sourceLocale;
$canEdit = ct_user_can_edit_post_locale($pdo, $post, $locale);
if (!$isSource && $canEdit && $post['type'] === 'theme' && ct_parse_theme_section_composition((string)$post['content']) !== null) {
    $packageEditor = $base . '/?page=admin/tools/content-translation/theme-section-edit&post_id=' . $postId . '&locale=' . urlencode($locale) . '&return_to=' . rawurlencode($returnUrl);
    if (!headers_sent()) {
        header('Location: ' . $packageEditor, true, 302);
        exit;
    }
    echo '<script>window.location.replace(' . json_encode($packageEditor, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ')</script>';
    echo '<p><a href="' . h($packageEditor) . '">' . h(__('Open Theme Section editor')) . '</a></p>';
    return;
}

$translationRow = $isSource ? null : ct_get_translation($pdo, $postId, $locale);
$canPublish = !$isSource && $canEdit && ct_user_can_publish_post_translation($pdo, $post, $locale);
if (($translationRow['status'] ?? '') === 'published' && !$canPublish) $canEdit = false;
$canChangeDates = !$isSource && $canEdit && ct_user_can_change_post_translation_dates($pdo, $post);
$profile = content_editor_profile($post['type'], $translationRow ? 'edit' : 'add', 'ct');
$profile['settings_label'] = 'Translation Settings';
$profile['title_required'] = false;
$profile['identity_maxlength'] = 255;
$profile['slug_pattern'] = '[a-zA-Z0-9_\/\-]*';
$profile['slug_help'] = __('Leave empty to generate one automatically from the translated title.');
$sourceMeta = is_string($post['meta'] ?? null) ? json_decode((string)$post['meta'], true) : [];
$translation = $isSource ? [
    'title' => (string)$post['title'],
    'slug' => (string)$post['slug'],
    'content' => (string)$post['content'],
    'meta_description' => is_array($sourceMeta) ? (string)($sourceMeta['meta_tags']['description'] ?? '') : '',
    'status' => ct_post_source_status($pdo, $post),
    'created_at' => (string)($post['created_at'] ?? ''),
    'updated_at' => (string)($post['updated_at'] ?? ''),
] : ($translationRow ?? ['title' => '', 'slug' => '', 'content' => '', 'meta_description' => '', 'status' => $canPublish ? 'published' : 'draft']);
$translationCreatedAt = (string)($translation['created_at'] ?? '');
$translationUpdatedAt = (string)($translation['updated_at'] ?? '');
$publishedTranslation = $isSource ? (ct_source_post_is_public($pdo, $post) ? $translation : null) : ct_get_published_translation($pdo, $postId, $locale);
$previewUrl = ct_post_url((string)($translation['slug'] !== '' ? $translation['slug'] : $post['slug']), $locale);
$isRtl = ct_locale_direction($pdo, $locale) === 'rtl';
$coreEditor = $base . '/?page=' . ($post['type'] === 'page' ? 'admin/pages/edit' : ($post['type'] === 'theme' ? 'admin/themes/edit' : 'admin/posts/edit')) . '&id=' . $postId;
$supportsFeatured = $localizedMediaSupported && !$isSource && in_array($post['type'], ['article', 'page'], true);
$mediaConsumer = $post['type'] === 'page' ? 'page' : 'post';
$featuredSelection = $supportsFeatured ? ct_featured_selection($pdo, $postId, $locale) : null;
$featuredMode = (string)($featuredSelection['mode'] ?? 'inherit');
$featuredId = (int)($featuredSelection['media_id'] ?? 0);
$featuredRow = $featuredId > 0 && function_exists('media_load_live') ? media_load_live($pdo, $featuredId) : null;
$selectedFeaturedData = $featuredRow && function_exists('media_filter_data') ? media_filter_data($pdo, $featuredRow, [
    'surface' => 'admin.content.translation', 'consumer' => $mediaConsumer, 'resource_id' => $postId,
    'field' => 'featured', 'content_locale' => $locale, 'selection_mode' => 'review',
], false) : null;
$selectedFeaturedUrl = is_array($selectedFeaturedData) ? (string)($selectedFeaturedData['url'] ?? '') : null;
$sourceFeatured = $supportsFeatured && function_exists('media_resolve_featured') ? media_resolve_featured($pdo, $post, [
    'surface' => 'admin.content.translation', 'consumer' => $mediaConsumer, 'resource_id' => $postId,
    'field' => 'featured', 'content_locale' => $sourceLocale,
]) : null;
$sourcePreviewPost = $post;
$sourcePreviewPost['display_image'] = is_array($sourceFeatured) ? (string)($sourceFeatured['url'] ?? '') : null;
$inheritedFeaturedUrl = $supportsFeatured && function_exists('media_post_display_url') ? media_post_display_url($sourcePreviewPost) : null;
$inheritedId = $inheritedFeaturedUrl === ($sourceFeatured['url'] ?? null) ? (int)($sourceFeatured['id'] ?? 0) : 0;
$legacyId = 0;
if ($canEdit && $inheritedFeaturedUrl && !$inheritedId && empty($post['thumbnail_media_id'])
    && $inheritedFeaturedUrl === ($post['thumbnail'] ?? null) && function_exists('media_legacy_thumbnail_id')) {
    $legacyId = (int)media_legacy_thumbnail_id($pdo, $inheritedFeaturedUrl, ct_current_user_id());
    if ($legacyId && !ct_media_is_available($pdo, $legacyId, $locale)) $legacyId = 0;
}
$featuredUrl = $featuredMode === 'media' ? $selectedFeaturedUrl : ($featuredMode === 'inherit' ? $inheritedFeaturedUrl : null);
$featuredLabel = $featuredMode === 'media' && $featuredRow
    ? (string)($featuredRow['filename'] ?? $featuredRow['title'] ?? '')
    : ($featuredMode === 'inherit' && $featuredUrl ? __('Source thumbnail') : '');
$featuredCompatible = $featuredMode !== 'media' || ($featuredRow && media_client_url($featuredRow, false) !== null && ct_media_is_available($pdo, $featuredId, $locale));
$pickerBaseUrl = $localizedMediaSupported ? $base . '/admin/modal_img/index.php?embedded=1' : '';
$pickerUrl = $localizedMediaSupported ? $pickerBaseUrl . '&' . media_picker_query([
    'surface' => 'admin.content.translation', 'consumer' => $mediaConsumer, 'resource_id' => $postId,
    'field' => 'featured', 'content_locale' => $locale, 'selection_mode' => 'review',
]) : '';
$localeLabel = $localizedMediaSupported ? ct_media_locale_label($locale) : strtoupper($locale);
$sourceLocaleLabel = $localizedMediaSupported ? ct_media_locale_label($sourceLocale) : strtoupper($sourceLocale);
$aiAvailable = !$isSource
    && $canEdit
    && in_array($post['type'], ['article', 'page'], true)
    && function_exists('plugin_is_active')
    && plugin_is_active('jyavani-ai')
    && defined('JAI_VERSION')
    && version_compare((string)JAI_VERSION, '0.4.0', '>=')
    && function_exists('user_can')
    && user_can($pdo, ct_current_user_id(), 'plugin.jyavani-ai.assistant.generate');
if ($aiAvailable) {
    $aiStatusHook = $post['type'] === 'article' ? 'admin_post_editor_status' : 'admin_page_editor_status';
    $aiSourceStatus = apply_filters($aiStatusHook, (string)$post['status'], $post, $pdo);
    if (!is_string($aiSourceStatus) || !in_array($aiSourceStatus, ['draft', 'published', 'private'], true)) {
        $aiAvailable = false;
    } else {
        $aiSourceStatus = function_exists('content_schedule_editor_status')
            ? content_schedule_editor_status($aiSourceStatus, $post)
            : $aiSourceStatus;
        $publishPermission = $post['type'] === 'article' ? 'core.posts.publish' : 'core.pages.publish';
        $aiAvailable = $aiSourceStatus === 'draft' || user_can($pdo, ct_current_user_id(), $publishPermission, [
            'owner_id' => (int)($post['created_by'] ?? 0),
        ]);
    }
}
$aiEndpoint = $base . '/?page=admin/tools/jyavani-ai/generate&action=generate';
?>

<div class="ct-admin ct-editor">
  <div class="ct-header">
    <div>
      <h2><?= $canEdit && !$isSource ? __('Edit Translation') : __('View Translation') ?> — <?= h($localeLabel) ?></h2>
      <p class="muted">
        <?= h((string)$post['title']) ?>
        <span class="badge"><?= $post['type'] === 'page' ? __('Page') : ($post['type'] === 'theme' ? __('Theme') : __('Post')) ?></span>
      </p>
    </div>
    <div class="ct-header-actions">
      <?php foreach ($locales as $targetLocale): ?>
        <?php if ($targetLocale === $locale) continue; ?>
        <a class="btn" href="<?= h($base . '/?page=admin/tools/content-translation/edit&post_id=' . $postId . '&locale=' . urlencode($targetLocale) . '&return_to=' . rawurlencode($returnUrl)) ?>"><?= h($localizedMediaSupported ? ct_media_locale_label($targetLocale) : strtoupper($targetLocale)) ?></a>
      <?php endforeach; ?>
      <a class="btn" href="<?= h($returnUrl) ?>"><?= __('Back') ?></a>
      <?php if ($isSource && $canEdit): ?><a class="btn btn-primary" href="<?= h($coreEditor) ?>"><?= __('Edit Source') ?></a><?php endif; ?>
      <?php if ($publishedTranslation): ?>
        <a class="btn" href="<?= h($previewUrl) ?>" target="_blank" rel="noopener"><?= __('Preview') ?></a>
      <?php endif; ?>
    </div>
  </div>

  <div class="ct-editor-stack">
    <section class="adam-card ct-translation-panel<?= $isRtl ? ' ct-rtl-editor' : '' ?>" dir="<?= $isRtl ? 'rtl' : 'ltr' ?>">
      <?php if ($isSource): ?><h2 class="edit-heading"><?= h(__('Canonical source')) ?> (<?= h($localeLabel) ?>)</h2><?php endif; ?>
      <?php if (!$canEdit || $isSource): ?>
        <div class="ct-field"><label><?= __('Title') ?></label><div class="ct-readonly"><?= h((string)$translation['title']) ?></div></div>
        <div class="ct-field"><label><?= __('Slug') ?></label><div class="ct-readonly"><code><?= h((string)$translation['slug']) ?></code></div></div>
        <div class="ct-field"><label><?= __('Meta description') ?></label><div class="ct-readonly"><?= h((string)$translation['meta_description']) ?></div></div>
        <div class="ct-field"><label><?= __('Status') ?></label><div class="ct-readonly"><?= h(ucfirst((string)$translation['status'])) ?></div></div>
        <div class="ct-content-dates">
          <div class="ct-field"><label><?= __('Created At') ?></label><div class="ct-readonly"><?= h((string)($translation['created_at'] ?? '')) ?></div></div>
          <div class="ct-field"><label><?= __('Updated At') ?></label><div class="ct-readonly"><?= h((string)($translation['updated_at'] ?? '')) ?></div></div>
        </div>
        <div class="ct-field"><label><?= __('Content') ?></label><pre class="ct-readonly ct-readonly-content ct-source-code"><?= h((string)$translation['content']) ?></pre></div>
      <?php else: ?>
      <form method="post" id="ct-form" action="<?= h($saveUrl) ?>" novalidate data-unsaved-guard>
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="post_id" value="<?= $postId ?>">
        <input type="hidden" name="locale" value="<?= h($locale) ?>">
        <input type="hidden" name="translation_state" value="<?= h($supportsFeatured ? ct_translation_editor_state($translationRow, $featuredSelection) : ct_translation_row_state_token($translationRow)) ?>">

        <?= content_editor_render_settings($profile, $translation, static function () use (
            $supportsFeatured, $featuredMode, $featuredId, $featuredUrl, $featuredLabel, $featuredCompatible
        ) { ?>
            <?php if ($supportsFeatured): ?>
            <fieldset class="ct-featured-panel">
              <legend><?= __('Localized featured media') ?></legend>
              <p class="muted"><?= __('YouTube remains the first display-image source. This selection is used when no valid YouTube thumbnail is present.') ?></p>
              <label><input type="radio" name="featured_mode" value="inherit"<?= $featuredMode === 'inherit' ? ' checked' : '' ?>> <?= __('Inherit source thumbnail') ?></label>
              <label><input type="radio" name="featured_mode" value="media"<?= $featuredMode === 'media' ? ' checked' : '' ?>> <?= __('Choose media for this locale') ?></label>
              <label><input type="radio" name="featured_mode" value="none"<?= $featuredMode === 'none' ? ' checked' : '' ?>> <?= __('No thumbnail') ?></label>
              <input type="hidden" id="ct-featured-media-id" name="featured_media_id" value="<?= $featuredId ?: '' ?>">
              <input type="hidden" name="featured_recovered_id" value="">
              <div class="ct-featured-preview<?= $featuredUrl ? '' : ' is-empty' ?>" id="ct-featured-preview">
                <?php if ($featuredUrl): ?><img src="<?= h($featuredUrl) ?>" alt=""><?php endif; ?>
                <span><?= h($featuredUrl ? $featuredLabel : __('No image selected')) ?></span>
              </div>
              <button type="button" class="btn" id="ct-featured-edit" hidden><?= __('Edit image') ?></button>
              <button type="button" class="btn" id="ct-featured-choose"><?= __('Open media picker') ?></button>
              <p id="ct-featured-warning" class="ct-featured-warning"<?= $featuredCompatible ? ' hidden' : '' ?>><?= __('This media is unavailable, private, or deleted for the selected locale. It may remain in a draft but cannot be published.') ?></p>
            </fieldset>
            <?php endif; ?>
        <?php }) ?>

        <?php if ($supportsFeatured) ct_render_media_usage_editor($locale, $featuredSelection); ?>
        <div class="ct-field">
          <?= content_editor_render_mount([
              'id' => 'ct-content-editor',
              'name' => 'content',
              'mode_name' => 'ct_editor_mode',
              'modes' => $profile['modes'],
              'value' => (string)$translation['content'],
              'initial_mode' => $post['type'] === 'theme' ? 'codemirror' : 'quill',
              'direction' => $isRtl ? 'rtl' : 'ltr',
              'label' => __('Content'),
          ]) ?>
        </div>

        <?= content_editor_render_publish_row($profile, $translation['status'], $canPublish ? ['draft', 'published'] : ['draft']) ?>

        <?php if ($canChangeDates): ?>
        <?= content_editor_render_dates($profile, $translation) ?>
        <?php elseif ($translationRow !== null): ?>
        <div class="ct-content-dates ct-content-dates--readonly">
          <div><span class="field-label"><?= __('Created At') ?></span><span class="field-note"><?= h($translationCreatedAt) ?></span></div>
          <div><span class="field-label"><?= __('Updated At') ?></span><span class="field-note"><?= h($translationUpdatedAt) ?></span></div>
        </div>
        <?php endif; ?>

        <?= content_editor_render_meta($profile, (string)($translation['meta_description'] ?? '')) ?>

        <div class="ct-actions">
          <button type="submit" class="adam-button" id="ct-save"><?= __('Save Translation') ?></button>
          <a class="adam-cancle" href="<?= h($returnUrl) ?>"><?= __('Cancel') ?></a>
          <button type="button" id="ct-delete" class="btn btn-danger"<?= $translationRow ? '' : ' hidden' ?>><?= __('Delete Translation') ?></button>
        </div>
      </form>
      <?php endif; ?>
    </section>

    <details class="ct-panel ct-source-panel">
      <summary><?= __('Original') ?> (<?= h($sourceLocaleLabel) ?>)</summary>
      <div class="ct-source-panel__body">
        <div class="ct-field">
          <label><?= __('Title') ?></label>
          <div class="ct-readonly"><?= h((string)$post['title']) ?></div>
        </div>
        <div class="ct-field">
          <label><?= __('Slug') ?></label>
          <div class="ct-readonly"><code><?= h((string)$post['slug']) ?></code></div>
        </div>
        <div class="ct-content-dates">
          <div class="ct-field"><label><?= __('Created At') ?></label><div class="ct-readonly"><?= h((string)($post['created_at'] ?? '')) ?></div></div>
          <div class="ct-field"><label><?= __('Updated At') ?></label><div class="ct-readonly"><?= h((string)($post['updated_at'] ?? '')) ?></div></div>
        </div>
        <div class="ct-field">
          <label><?= __('Content') ?></label>
          <pre class="ct-readonly ct-readonly-content ct-source-code"><?= h((string)$post['content']) ?></pre>
        </div>
      </div>
    </details>
  </div>
</div>

<?php if ($canEdit && !$isSource): ?>
<div id="ct-delete-modal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.5); align-items:center; justify-content:center; z-index:5000;">
  <div style="background:var(--adam-card,#fff); color:inherit; padding:2rem; border-radius:8px; max-width:400px; width:90%;">
    <h3 style="margin-top:0;"><?= __('Delete Translation') ?></h3>
    <p><?= __('Delete this translation? This cannot be undone.') ?></p>
    <div style="display:flex; gap:10px; justify-content:flex-end;">
      <button type="button" id="ct-delete-cancel" class="btn"><?= __('Cancel') ?></button>
      <button type="button" id="ct-delete-confirm" class="btn btn-danger"><?= __('Delete') ?></button>
    </div>
  </div>
</div>

<script>
function initContentTranslationEditor(){
  const form = document.getElementById('ct-form');
  const pickerContext = <?= json_encode(['surface' => 'admin.content.translation', 'consumer' => $mediaConsumer, 'resource_id' => $postId, 'field' => 'featured', 'content_locale' => $locale, 'selection_mode' => 'review'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const inlinePickerContext = <?= json_encode(['surface' => 'admin.content.translation', 'consumer' => $mediaConsumer, 'resource_id' => $postId, 'field' => 'content', 'content_locale' => $locale, 'selection_mode' => 'review'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const inheritedFeaturedPreview = <?= json_encode(['id' => $inheritedId ?: $legacyId, 'legacy' => $legacyId > 0, 'url' => $inheritedFeaturedUrl, 'label' => $inheritedFeaturedUrl ? __('Source thumbnail') : ''], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const emptyFeaturedLabel = <?= json_encode(__('No image selected'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  let selectedFeaturedPreview = <?= json_encode(['url' => $selectedFeaturedUrl, 'label' => $featuredRow ? (string)($featuredRow['filename'] ?? $featuredRow['title'] ?? '') : '', 'compatible' => $featuredCompatible], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  function notify(type, msg) {
    if (window.NewNotifToast && typeof window.NewNotifToast.show === 'function') {
      window.NewNotifToast.show({ message: msg, type: type });
      return;
    }
    const toast = window.safeToast || window.showToast;
    if (typeof toast === 'function') toast(msg, type);
  }

  const editor = window.JyavaniEditor.mount('#ct-content-editor', {
    context: {
      owner: 'plugin.content-translation',
      resourceType: <?= json_encode((string)$post['type']) ?>,
      operation: <?= json_encode($translationRow === null ? 'add' : 'edit') ?>,
      resourceId: <?= $postId ?>,
      locale: <?= json_encode($locale) ?>,
      canUpdate: true,
      adminBasePath: <?= json_encode($base) ?>
    },
    mediaUrl: <?= json_encode($pickerBaseUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    fileUrl: <?= json_encode($base . '/admin/modal_file/index.php?embedded=1&tab=library', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    mediaContext: inlinePickerContext,
    adapters: {
      pickMedia: function(request) {
        return request.defaults.pickMedia(request).then(function(detail) {
          const media = detail?.media && typeof detail.media === 'object' ? detail.media : detail;
          if (media && media.extensions?.content_translation?.available === false) {
            throw new Error(<?= json_encode(__('This media is not available for the content language.')) ?>);
          }
          return detail;
        });
      }
    },
    confirmLossy: function() {
      return window.confirm(<?= json_encode(__('Complex HTML detected. Switching to Quill removes unsupported markup. Continue?')) ?>);
    }
  });
  editor.on('error', function(event) {
    notify('error', event.error?.message || <?= json_encode(__('Editor action failed.')) ?>);
  });

  <?php if ($aiAvailable): ?>
  let aiRequestPending = false;
  editor.registerButton({
    id: 'plugin.content-translation.ai-translate',
    label: <?= json_encode(__('Translate with AI')) ?>,
    title: <?= json_encode(__('Translate the source content into this language with Jyavani AI.')) ?>,
    priority: 20,
    enabled: function() { return !aiRequestPending; },
    onActivate: async function() {
      const revision = editor.getRevision();
      if (editor.getContent().trim() !== '' && !window.confirm(<?= json_encode(__('Replace the current translation with an AI-generated draft?')) ?>)) return;
      aiRequestPending = true;
      notify('info', <?= json_encode(__('Jyavani AI is translating the source content...')) ?>);
      const controller = new AbortController();
      const timeout = window.setTimeout(function(){ controller.abort(); }, 80000);
      try {
        const response = await fetch(<?= json_encode($aiEndpoint, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, {
          method: 'POST',
          credentials: 'same-origin',
          cache: 'no-store',
          signal: controller.signal,
          headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-Token': form.elements.csrf_token.value,
            'X-Requested-With': 'XMLHttpRequest'
          },
          body: JSON.stringify({
            resource_type: <?= json_encode((string)$post['type']) ?>,
            editor_operation: 'edit',
            resource_id: <?= $postId ?>,
            editor_mode: editor.getMode(),
            operation: 'translate',
            target: 'document',
            instruction: <?= json_encode('Translate into ' . $localeLabel . '. Preserve HTML structure, links, media references, shortcodes, and factual meaning.', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
            content: <?= json_encode((string)$post['content'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
            revision: revision
          })
        });
        const data = await response.json().catch(function(){ return null; });
        if (!response.ok || !data || data.ok !== true || typeof data.html !== 'string') {
          throw new Error(data?.error || <?= json_encode(__('AI translation failed.')) ?>);
        }
        try {
          editor.setContent(data.html, { ifRevision: revision, source: 'plugin.content-translation.ai' });
        } catch (error) {
          if (error?.code !== 'EDITOR_LOSSY_MODE_CHANGE') throw error;
          await editor.setMode('codemirror');
          editor.setContent(data.html, { ifRevision: editor.getRevision(), source: 'plugin.content-translation.ai' });
        }
        editor.focus();
        notify('success', <?= json_encode(__('AI translation draft is ready for review.')) ?>);
      } catch (error) {
        notify('error', error?.name === 'AbortError' ? <?= json_encode(__('AI translation timed out.')) ?> : (error?.message || <?= json_encode(__('AI translation failed.')) ?>));
      } finally {
        window.clearTimeout(timeout);
        aiRequestPending = false;
      }
    }
  });
  <?php endif; ?>

  function renderFeaturedPreview() {
    const preview = document.getElementById('ct-featured-preview');
    if (!preview) return;
    const mode = form.querySelector('[name="featured_mode"]:checked')?.value || 'inherit';
    const state = mode === 'inherit' ? inheritedFeaturedPreview : (mode === 'media' ? selectedFeaturedPreview : null);
    const id = mode === 'inherit' ? inheritedFeaturedPreview.id : Number(form.elements.featured_media_id.value);
    const edit = document.getElementById('ct-featured-edit');
    edit.hidden = !state?.url || !id || state.compatible === false || !window.JyavaniMediaPlacement;
    edit.dataset.id = edit.hidden ? '' : String(id);
    let image = preview.querySelector('img');
    if (!state || !state.url) {
      if (image) image.remove();
      preview.classList.add('is-empty');
      preview.querySelector('span').textContent = emptyFeaturedLabel;
    } else {
      if (!image) {
        image = document.createElement('img');
        image.alt = '';
        preview.prepend(image);
      }
      image.src = state.url;
      if (edit.hidden) delete image.dataset.mediaId;
      else image.dataset.mediaId = String(id);
      preview.querySelector('span').textContent = state.label || '';
      preview.classList.remove('is-empty');
    }
    const warning = document.getElementById('ct-featured-warning');
    if (warning) warning.hidden = mode !== 'media' || selectedFeaturedPreview.compatible !== false;
  }

  function selectFeatured(detail) {
    if (!detail || !detail.id || !detail.context || !form.elements.featured_media_id) return;
    const context = detail.context;
    if (context.consumer !== pickerContext.consumer || Number(context.resource_id) !== pickerContext.resource_id
        || context.field !== pickerContext.field || context.content_locale !== pickerContext.content_locale) return;
    form.elements.featured_media_id.value = String(detail.id);
    form.elements.featured_recovered_id.value = '';
    form.dispatchEvent(new CustomEvent('jyavani:media:featured', { bubbles: true, detail }));
    form.querySelector('[name="featured_mode"][value="media"]').checked = true;
    const localeAvailable = detail.extensions?.content_translation?.available !== false;
    selectedFeaturedPreview = {
      url: detail.protected_url || detail.url || '',
      label: detail.filename || detail.title || ('Media #' + detail.id),
      compatible: localeAvailable && detail.visibility === 'public' && detail.storage_disk === 'public' && detail.access_scope === 'public'
    };
    renderFeaturedPreview();
  }
  form.querySelectorAll('[name="featured_mode"]').forEach(function(input){ input.addEventListener('change', renderFeaturedPreview); });
  renderFeaturedPreview();
  const editFeatured = document.getElementById('ct-featured-edit');
  editFeatured?.addEventListener('click', async () => {
    const id = editFeatured.dataset.id;
    if (!id) return;
    try {
      const detail = await window.openMediaSelector({ form, context: pickerContext, edit: { id: Number(id) }, maxWidth: '760px' });
      if (!detail || !form.isConnected || id !== editFeatured.dataset.id || Number(detail.id) !== Number(id)) return;
      // Edit metadata without converting an inherited selection to an explicit one.
      if (inheritedFeaturedPreview.legacy && form.elements.featured_mode.value === 'inherit') {
        form.elements.featured_recovered_id.value = id;
      }
      form.dispatchEvent(new CustomEvent('jyavani:media:featured', { bubbles: true, detail }));
    } catch (error) { notify('error', <?= json_encode(__('Media not found')) ?>); }
  });
  document.getElementById('ct-featured-preview')?.addEventListener('click', event => {
    if (event.target.matches('img[data-media-id]')) editFeatured.click();
  });
  document.getElementById('ct-featured-choose')?.addEventListener('click', function(){
    const url = <?= json_encode($pickerUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    if (typeof window.openMediaSelector !== 'function') return;
    window.openMediaSelector({ url: url, maxWidth: '980px', form, context: pickerContext })
      .then(selectFeatured)
      .catch(function(error){ console.warn('[content-translation] featured media picker failed', error); notify('error', <?= json_encode(__('Network error.')) ?>); });
  });

  const modal = document.getElementById('ct-delete-modal');
  const deleteButton = document.getElementById('ct-delete');
  let deleting = false;
  form.addEventListener('submit', event => {
    if (deleting || modal.style.display === 'flex') event.preventDefault();
  });
  const lifecycle = window.JyavaniEditor.mountForm(form, {
    editor,
    success: data => data?.success === true && /^[a-f0-9]{64}$/.test(data.translation_state),
    values: data => ({ translation_state: data.translation_state, slug: data.slug, ...data.dates }),
    onSaved: () => { deleteButton.hidden = false; }
  });

  function openModal() {
    if (lifecycle.isSaving()) return;
    modal.style.display = 'flex';
    document.body.style.overflow = 'hidden';
  }
  function closeModal() {
    modal.style.display = 'none';
    document.body.style.overflow = '';
  }
  modal.addEventListener('click', function(e){ if (e.target === modal) closeModal(); });
  document.addEventListener('keydown', function(e){ if (e.key === 'Escape') closeModal(); });
  deleteButton.addEventListener('click', openModal);
  document.getElementById('ct-delete-cancel').addEventListener('click', closeModal);

  document.getElementById('ct-delete-confirm').addEventListener('click', async function() {
    if (deleting || lifecycle.isSaving()) return;
    deleting = true;
    const fd = new FormData();
    fd.set('csrf_token', form.querySelector('[name=csrf_token]').value);
    fd.set('post_id', '<?= $postId ?>');
    fd.set('locale', form.elements.locale.value);
    fd.set('translation_state', form.elements.translation_state.value);
    try {
      const res = await fetch(<?= json_encode($deleteUrl, JSON_HEX_TAG | JSON_HEX_AMP) ?>, { method: 'POST', body: fd, credentials: 'same-origin' });
      const data = await res.json();
      if (data.success) {
        window.location.href = <?= json_encode($returnUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
      } else {
        closeModal();
        notify('error', data.error || <?= json_encode(__('Delete failed.')) ?>);
      }
    } catch (err) {
      closeModal();
      notify('error', <?= json_encode(__('Network error.')) ?>);
    } finally {
      deleting = false;
    }
  });
}
if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initContentTranslationEditor, { once: true });
} else {
  initContentTranslationEditor();
}
</script>
<?php endif; ?>
