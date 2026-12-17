<?php
declare(strict_types=1);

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
