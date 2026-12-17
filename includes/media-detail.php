<?php
declare(strict_types=1);

// A picker can save shared values only through the explicit Library action.
// Bind the revision to the same language, profile, translation and alias.
add_filter('media_picker_metadata_revision', static function ($state, array $row, array $context, PDO $pdo, bool $lock) {
    if (!is_array($state) || !ct_media_placement_picker($context)) return $state;
    $locale = ct_media_translation_context($pdo, $context);
    $actor = ct_current_user_id();
    if (!$locale || !ct_user_can_workspace($pdo, $actor) || !ct_user_has_locale_edit_grant($pdo, $actor, $locale, $lock)) return null;
    $id = (int)$row['id'];
    $locked = $lock ? ct_lock_media_extension_state($pdo, $id, [$locale]) : null;
    $profile = $lock ? $locked['profile'] : ct_media_profile($pdo, $id);
    if (!$profile && $locale !== content_default_locale() && !ct_user_has_locale_edit_grant($pdo, $actor, content_default_locale(), $lock)) return null;
    if ($lock ? (($profile['availability_policy'] ?? 'all') !== 'all' && !in_array($locale, $locked['available_locales'], true))
        : !ct_media_is_available($pdo, $id, $locale)) return null;
    $translation = $lock ? ($locked['translations'][$locale] ?? null) : ct_media_translation($pdo, $id, $locale);
    $alias = $lock ? ($locked['aliases'][$locale] ?? null) : ct_media_alias($pdo, $id, $locale);
    $state['content-translation'] = [ct_media_profile_state($profile, []), ct_media_translation_state($translation), ct_media_alias_state($alias)];
    return $state;
}, 10, 5);

add_filter('media_picker_metadata_input', static function (array $input, array $patch, array $extensions, array $row, array $context, PDO $pdo): array {
    if (!ct_media_placement_picker($context)) return $input;
    $locale = ct_media_translation_context($pdo, $context);
    if (!$locale || !$pdo->inTransaction()) throw new AssetLifecycleAccessDenied();
    $id = (int)$row['id'];
    $profile = ct_media_profile($pdo, $id);
    $fields = [];
    if ($patch && $locale !== ($profile['metadata_source_locale'] ?? content_default_locale())) {
        $existing = ct_media_translation($pdo, $id, $locale);
        // The picker only displays current, published text. Never replace or
        // publish an unseen draft or stale translation as a side effect.
        if ($existing && ($existing['status'] !== 'published' || $existing['source_fingerprint'] !== ct_media_source_fingerprint($row))) {
            throw new MediaMetadataRejected(__('Review this translation in the Media Library before saving.'));
        }
        $fields = ['translation_locale'=>$locale, 'translation_state'=>ct_media_translation_state($existing), 'translation_status'=>'published'];
        foreach (['title','caption','credit'] as $key) {
            $value = $patch[$key] ?? $existing[$key] ?? null;
            if ($value === null) continue;
            $fields[$key . '_set'] = '1';
            $fields[$key] = $value;
        }
        $fields['alt_mode'] = isset($patch['alt']) ? ($patch['alt'] === '' ? 'decorative' : 'text') : ($existing['alt_mode'] ?? 'inherit');
        if ($fields['alt_mode'] === 'text') $fields['alt'] = $patch['alt'] ?? $existing['alt'];
        foreach (['title','alt','caption','credit'] as $key) {
            if (strlen($fields[$key] ?? '') > 4096) throw new MediaMetadataRejected(__('Review this translation in the Media Library before saving.'));
        }
    }
    $slug = $extensions['content-translation']['slug'] ?? null;
    if ($slug !== null) {
        if (!is_string($slug) || strlen($slug) > 191 || ct_media_alias_slug($slug) !== $slug) throw new InvalidArgumentException();
        $owner = $slug === '' ? 0 : ct_media_url_owner($pdo, $locale, $slug);
        if ($owner && $owner !== $id) throw new MediaMetadataRejected(__('This media URL slug is already in use for that language.'));
        $fields += ['media_alias_locale'=>$locale, 'media_alias_state'=>ct_media_alias_state(ct_media_alias($pdo, $id, $locale)),
            'media_alias_custom'=>$slug === '' ? '0' : '1', 'media_alias_slug'=>$slug];
    }
    if ($fields) $input['media_extension']['content-translation'] = $fields;
    return $input;
}, 10, 6);

// Full library and picker detail share the same data, scoped to the actor's grants.
add_action('media_admin_detail_after_fields', static function (array $row, array $data, array $context, PDO $pdo): void {
    if (ct_media_placement_picker($context) || !ct_user_can_workspace($pdo)) return;
    $id = (int)$row['id'];
    $profile = ct_media_profile($pdo, $id);
    $contextLocale = ct_media_translation_context($pdo, $context);
    $source = (string)($profile['metadata_source_locale'] ?? content_default_locale());
    $actor = ct_current_user_id();
    if (!ct_user_has_locale_edit_grant($pdo, $actor, $contextLocale ?? $source)) return;

    $labels = [];
    $translations = [];
    foreach ($contextLocale === null ? ct_content_locales($pdo) : [$contextLocale] as $locale) {
        if (!ct_user_has_locale_edit_grant($pdo, $actor, $locale)) continue;
        $labels[$locale] = ct_media_locale_label($locale);
        if ($locale === $source) continue;
        $translation = ct_media_translation($pdo, $id, $locale);
        $translations[$locale] = [
            'title' => $translation['title'] ?? null, 'caption' => $translation['caption'] ?? null,
            'credit' => $translation['credit'] ?? null, 'alt' => $translation['alt'] ?? null,
            'alt_mode' => $translation['alt_mode'] ?? 'inherit', 'status' => $translation['status'] ?? 'draft',
            'state' => ct_media_translation_state($translation),
        ];
    }
    $config = [
        'id' => $id, 'source' => $source, 'locale' => $contextLocale, 'labels' => $labels,
        'sourceValues' => array_intersect_key($row, array_flip(['title', 'alt', 'caption', 'credit'])),
        'translations' => $translations, 'emptyState' => ct_media_translation_state(null),
        'original' => __('Original'), 'pendingDelete' => __('This media translation will be deleted when you save.'),
    ];
    $esc = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $prefix = 'ct-media-translation-' . $id;
    ?>
    <div class="ct-media-translation-controls" id="<?= $prefix ?>-controls" hidden>
      <?php foreach (['title' => __('Use translated title'), 'caption' => __('Use translated caption'), 'credit' => __('Use translated credit')] as $field => $label): ?>
        <label class="ct-check"><input class="adam-choice" type="checkbox" name="ct_<?= $field ?>_set" id="<?= $prefix ?>-<?= $field ?>-set"> <?= $esc($label) ?></label>
      <?php endforeach; ?>
      <label><?= $esc(__('Alt text mode')) ?>
        <select name="ct_alt_mode" id="<?= $prefix ?>-alt-mode">
          <option value="inherit"><?= $esc(__('Inherit original')) ?></option>
          <option value="text"><?= $esc(__('Translated text')) ?></option>
          <option value="decorative"><?= $esc(__('Decorative (empty alt)')) ?></option>
        </select>
      </label>
      <label><?= $esc(__('Translation status')) ?>
        <select name="ct_translation_status" id="<?= $prefix ?>-status">
          <option value="draft"><?= $esc(__('Draft')) ?></option>
          <option value="published"><?= $esc(__('Published')) ?></option>
        </select>
      </label>
      <input type="hidden" name="ct_translation_operation" value="save">
      <details data-ct-delete-options>
        <summary><?= $esc(__('Delete selected translation')) ?></summary>
        <p class="muted" id="<?= $prefix ?>-delete-note" data-ct-delete-note role="status"><?= $esc(__('This affects only the selected translation; original metadata is retained.')) ?></p>
        <button type="button" class="btn btn-danger" id="<?= $prefix ?>-delete" data-ct-delete><?= $esc(__('Delete selected translation')) ?></button>
      </details>
    </div>
    <ct-media-detail hidden data-config="<?= $esc(json_encode($config, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)) ?>"></ct-media-detail>
    <?php
}, 10, 4);
