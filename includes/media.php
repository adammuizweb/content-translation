<?php
declare(strict_types=1);

function ct_localized_media_supported(): bool {
    foreach (['media_extension_context', 'media_extension_input', 'media_picker_query', 'media_load_live', 'media_client_url',
        'media_filter_data', 'media_public_extensions', 'media_create_before_publication', 'media_mutation_response',
        'media_admin_list_badges', 'media_public_file_descriptor', 'media_serve_public_file', 'media_post_image_alt'] as $function) {
        if (!function_exists($function)) return false;
    }
    return class_exists('ResourceLifecycleDatabase');
}

function ct_localized_media_state_exists(PDO $pdo): bool {
    $count = $pdo->query('SELECT (SELECT COUNT(*) FROM ct_media_profiles) + (SELECT COUNT(*) FROM ct_media_translations) + (SELECT COUNT(*) FROM ct_media_aliases) + (SELECT COUNT(*) FROM ct_post_featured_media) + (SELECT COUNT(*) FROM ct_media_urls) + (SELECT COUNT(*) FROM ct_media_usages WHERE slug IS NOT NULL OR role = \'featured\')')->fetchColumn();
    return (int)$count > 0;
}

function ct_ensure_media_schema(PDO $pdo): void {
    static $done = [];
    $key = spl_object_id($pdo);
    if (isset($done[$key])) return;
    $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $probe = $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name IN ('ct_media_profiles','ct_media_available_locales','ct_media_translations','ct_media_aliases','ct_post_featured_media','ct_media_urls','ct_media_usages')");
    } elseif ($driver === 'mysql') {
        $probe = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('ct_media_profiles','ct_media_available_locales','ct_media_translations','ct_media_aliases','ct_post_featured_media','ct_media_urls','ct_media_usages')");
    } else {
        throw new RuntimeException('Localized media schema is unavailable.');
    }
    if ((int)$probe->fetchColumn() !== 7) throw new RuntimeException('Localized media schema is unavailable.');
    $done[$key] = true;
}

function ct_media_locale_is_valid(PDO $pdo, string $locale): bool {
    return preg_match('/\A[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})?\z/D', $locale) === 1
        && in_array($locale, ct_content_locales($pdo), true);
}

function ct_media_locale_label(string $locale): string {
    $presets = function_exists('content_locale_presets') ? content_locale_presets() : [];
    $base = strtolower(strtok($locale, '-') ?: $locale);
    $name = trim((string)($presets[$locale] ?? $presets[$base] ?? ''));
    return $name !== '' ? __($name) . ' (' . $locale . ')' : strtoupper($locale);
}

function ct_media_translation_context(PDO $pdo, array $context): ?string {
    $surface = (string)($context['surface'] ?? '');
    $contextual = $surface === 'admin.content.translation'
        || ($surface === 'admin.content.editor' && ($context['selection_mode'] ?? '') === 'review')
        || $surface === 'admin.media.list'
        || ($surface === 'admin.media.detail' && ($context['consumer'] ?? '') === 'media-list');
    if (!$contextual) return null;
    $locale = trim((string)($context['content_locale'] ?? ''));
    return ct_media_locale_is_valid($pdo, $locale) ? $locale : null;
}

function ct_media_placement_picker(array $context): bool {
    return ($context['selection_mode'] ?? '') === 'review'
        && in_array($context['surface'] ?? '', ['admin.content.editor', 'admin.content.translation'], true)
        && in_array($context['consumer'] ?? '', ['post', 'page'], true)
        && in_array($context['field'] ?? '', ['featured', 'content'], true);
}

function ct_media_source_fingerprint(array $row): string {
    $state = [];
    foreach (['id', 'title', 'alt', 'caption', 'credit'] as $key) $state[$key] = $row[$key] ?? null;
    return hash('sha256', json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
}

function &ct_media_list_cache(PDO $pdo): array {
    static $cache = [];
    $key = spl_object_id($pdo);
    if (!isset($cache[$key])) $cache[$key] = ['profiles' => [], 'availability' => [], 'translations' => [], 'aliases' => []];
    return $cache[$key];
}

function ct_prime_media_list_cache(PDO $pdo, array $rows, string $locale): void {
    $ids = array_values(array_unique(array_filter(array_map(static fn(array $row): int => (int)($row['id'] ?? 0), $rows))));
    if ($ids === [] || !ct_media_locale_is_valid($pdo, $locale)) return;
    ct_ensure_media_schema($pdo);
    $cache = &ct_media_list_cache($pdo);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    foreach ($ids as $id) {
        $cache['profiles'][$id] = null;
        $cache['availability'][$id . ':' . $locale] = false;
        $cache['translations'][$id . ':' . $locale] = null;
        $cache['aliases'][$id . ':' . $locale] = null;
    }
    $stmt = $pdo->prepare("SELECT * FROM ct_media_profiles WHERE media_id IN ({$placeholders})");
    $stmt->execute($ids);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $cache['profiles'][(int)$row['media_id']] = $row;
    $stmt = $pdo->prepare("SELECT media_id FROM ct_media_available_locales WHERE locale = ? AND media_id IN ({$placeholders})");
    $stmt->execute(array_merge([$locale], $ids));
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) $cache['availability'][(int)$id . ':' . $locale] = true;
    foreach (['translations' => 'ct_media_translations', 'aliases' => 'ct_media_aliases'] as $bucket => $table) {
        $stmt = $pdo->prepare("SELECT * FROM {$table} WHERE locale = ? AND media_id IN ({$placeholders})");
        $stmt->execute(array_merge([$locale], $ids));
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $cache[$bucket][(int)$row['media_id'] . ':' . $locale] = $row;
    }
}

function ct_featured_source_fingerprint(array $post): string {
    return hash('sha256', json_encode([
        'post_id' => (int)($post['id'] ?? 0),
        'thumbnail_media_id' => isset($post['thumbnail_media_id']) ? (int)$post['thumbnail_media_id'] : null,
        'thumbnail' => $post['thumbnail'] ?? null,
        'youtube' => $post['youtube'] ?? null,
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
}

function ct_media_profile(PDO $pdo, int $mediaId): ?array {
    if ($mediaId <= 0) return null;
    $cache = &ct_media_list_cache($pdo);
    if (array_key_exists($mediaId, $cache['profiles'])) return $cache['profiles'][$mediaId];
    ct_ensure_media_schema($pdo);
    $stmt = $pdo->prepare('SELECT * FROM ct_media_profiles WHERE media_id = ? LIMIT 1');
    $stmt->execute([$mediaId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function ct_media_available_locales(PDO $pdo, int $mediaId): array {
    ct_ensure_media_schema($pdo);
    $stmt = $pdo->prepare('SELECT locale FROM ct_media_available_locales WHERE media_id = ? ORDER BY locale');
    $stmt->execute([$mediaId]);
    return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function ct_media_is_available(PDO $pdo, int $mediaId, string $locale): bool {
    $profile = ct_media_profile($pdo, $mediaId);
    if (!$profile || (string)$profile['availability_policy'] === 'all') return true;
    $cache = &ct_media_list_cache($pdo);
    $key = $mediaId . ':' . $locale;
    if (array_key_exists($key, $cache['availability'])) return $cache['availability'][$key];
    $stmt = $pdo->prepare('SELECT 1 FROM ct_media_available_locales WHERE media_id = ? AND locale = ? LIMIT 1');
    $stmt->execute([$mediaId, $locale]);
    return (bool)$stmt->fetchColumn();
}

function ct_media_translation(PDO $pdo, int $mediaId, string $locale): ?array {
    $cache = &ct_media_list_cache($pdo);
    $key = $mediaId . ':' . $locale;
    if (array_key_exists($key, $cache['translations'])) return $cache['translations'][$key];
    ct_ensure_media_schema($pdo);
    $stmt = $pdo->prepare('SELECT * FROM ct_media_translations WHERE media_id = ? AND locale = ? LIMIT 1');
    $stmt->execute([$mediaId, $locale]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function ct_media_alias(PDO $pdo, int $mediaId, string $locale): ?array {
    $cache = &ct_media_list_cache($pdo);
    $key = $mediaId . ':' . $locale;
    if (array_key_exists($key, $cache['aliases'])) return $cache['aliases'][$key];
    ct_ensure_media_schema($pdo);
    $stmt = $pdo->prepare('SELECT * FROM ct_media_aliases WHERE media_id = ? AND locale = ? LIMIT 1');
    $stmt->execute([$mediaId, $locale]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function ct_media_alias_state(?array $alias): string {
    $state = $alias === null ? ['missing' => true] : array_intersect_key($alias, array_flip([
        'media_id', 'locale', 'slug', 'created_by', 'updated_by', 'created_at', 'updated_at',
    ]));
    return hash('sha256', json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
}

function ct_media_alias_slug(string $value): string {
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9_-]+/', '-', $value) ?? '';
    return trim(preg_replace('/-+/', '-', $value) ?? '', '-_');
}

function ct_media_alias_url(string $locale, string $slug): string {
    $prefix = $locale === content_default_locale() ? '' : '/' . rawurlencode($locale);
    return $prefix . '/media/' . rawurlencode($slug) . '/';
}

function ct_media_legacy_alias_redirect_url(array $row): ?string {
    $url = media_client_url($row, false);
    $scheme = is_string($url) ? strtolower((string)parse_url($url, PHP_URL_SCHEME)) : '';
    return in_array($scheme, ['http', 'https'], true) ? $url : null;
}

function ct_media_profile_state(?array $profile, array $availableLocales): string {
    sort($availableLocales);
    $state = $profile === null ? ['missing' => true] : array_intersect_key($profile, array_flip([
        'media_id', 'metadata_source_locale', 'availability_policy', 'source_fingerprint',
        'created_by', 'updated_by', 'created_at', 'updated_at',
    ]));
    $state['available_locales'] = array_values($availableLocales);
    return hash('sha256', json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
}

function ct_media_translation_state(?array $translation): string {
    $state = $translation === null ? ['missing' => true] : array_intersect_key($translation, array_flip([
        'media_id', 'locale', 'title', 'alt', 'alt_mode', 'caption', 'credit', 'status',
        'source_fingerprint', 'created_by', 'updated_by', 'created_at', 'updated_at',
    ]));
    return hash('sha256', json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
}

function ct_lock_media_extension_state(PDO $pdo, int $mediaId, array $translationLocales): array {
    $suffix = $pdo->inTransaction() && in_array((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME), ['mysql', 'pgsql'], true) ? ' FOR UPDATE' : '';
    $profileStmt = $pdo->prepare('SELECT * FROM ct_media_profiles WHERE media_id = ? LIMIT 1' . $suffix);
    $profileStmt->execute([$mediaId]);
    $profile = $profileStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    $availableStmt = $pdo->prepare('SELECT locale FROM ct_media_available_locales WHERE media_id = ? ORDER BY locale' . $suffix);
    $availableStmt->execute([$mediaId]);
    $available = array_map('strval', $availableStmt->fetchAll(PDO::FETCH_COLUMN));
    $translations = [];
    $translationLocales = array_values(array_unique(array_filter(array_map('strval', $translationLocales))));
    sort($translationLocales);
    if ($translationLocales !== []) {
        $placeholders = implode(',', array_fill(0, count($translationLocales), '?'));
        $stmt = $pdo->prepare("SELECT * FROM ct_media_translations WHERE media_id = ? AND locale IN ({$placeholders}) ORDER BY locale" . $suffix);
        $stmt->execute(array_merge([$mediaId], $translationLocales));
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $translations[(string)$row['locale']] = $row;
    }
    $aliases = [];
    if ($translationLocales !== []) {
        $placeholders = implode(',', array_fill(0, count($translationLocales), '?'));
        $stmt = $pdo->prepare("SELECT * FROM ct_media_aliases WHERE media_id = ? AND locale IN ({$placeholders}) ORDER BY locale" . $suffix);
        $stmt->execute(array_merge([$mediaId], $translationLocales));
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $aliases[(string)$row['locale']] = $row;
    }
    return ['profile' => $profile, 'available_locales' => $available, 'translations' => $translations, 'aliases' => $aliases];
}

function ct_featured_selection(PDO $pdo, int $postId, string $locale, string $role = 'featured', bool $lock = false): ?array {
    ct_ensure_media_schema($pdo);
    $suffix = $lock && $pdo->inTransaction() && in_array((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME), ['mysql', 'pgsql'], true) ? ' FOR UPDATE' : '';
    $stmt = $pdo->prepare('SELECT f.*, u.title_override, u.slug AS usage_slug, u.media_id AS usage_media_id FROM ct_post_featured_media f
        LEFT JOIN ct_media_usages u ON u.post_id=f.post_id AND u.locale=f.locale AND u.usage_key=f.role
        WHERE f.post_id = ? AND f.locale = ? AND f.role = ? LIMIT 1' . $suffix);
    $stmt->execute([$postId, $locale, $role]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function ct_featured_selection_state(?array $row): string {
    $state = $row === null ? ['missing' => true] : array_intersect_key($row, array_flip([
        'post_id', 'locale', 'role', 'mode', 'media_id', 'alt_override', 'caption_override', 'title_override', 'usage_slug', 'usage_media_id',
        'source_fingerprint', 'updated_by', 'created_at', 'updated_at',
    ]));
    return hash('sha256', json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
}

function ct_translation_editor_state(?array $translation, ?array $selection): string {
    return hash('sha256', ct_translation_row_state_token($translation) . ':' . ct_featured_selection_state($selection));
}

function ct_media_public_row(PDO $pdo, int $mediaId, string $locale, bool $lock = false): ?array {
    if (!function_exists('media_load_live') || !function_exists('media_client_url')) return null;
    $row = media_load_live($pdo, $mediaId, $lock);
    if (!$row || media_client_url($row, false) === null) return null;
    if ($lock && $pdo->inTransaction()) {
        $state = ct_lock_media_extension_state($pdo, $mediaId, []);
        if (($state['profile']['availability_policy'] ?? 'all') !== 'all' && !in_array($locale, $state['available_locales'], true)) return null;
    } elseif (!ct_media_is_available($pdo, $mediaId, $locale)) return null;
    return $row;
}

function ct_featured_candidate_from_input(PDO $pdo, array $input, string $locale, array $post, string $status): array {
    $mode = trim((string)($input['featured_mode'] ?? 'inherit'));
    if (!in_array($mode, ['inherit', 'media', 'none'], true)) throw new InvalidArgumentException('Invalid localized featured media mode.');
    $mediaId = $mode === 'media' ? (int)($input['featured_media_id'] ?? 0) : null;
    if ($mode === 'media' && $mediaId <= 0) throw new InvalidArgumentException('Choose media for the localized thumbnail.');
    if ($status === 'published' && $mode === 'media' && ct_media_public_row($pdo, (int)$mediaId, $locale) === null) {
        throw new InvalidArgumentException('Published translations require available public media.');
    }
    $recoveredId = 0;
    if ($mode === 'inherit' && ($input['featured_recovered_id'] ?? '') !== '') {
        $recoveredId = filter_var($input['featured_recovered_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$recoveredId) throw new InvalidArgumentException('Invalid image metadata.');
    }
    return compact('mode', 'mediaId', 'recoveredId') + ['source_fingerprint' => ct_featured_source_fingerprint($post)] + ct_media_featured_fields($input);
}

// Resolve the locked source again. Translation saves must not write to the source post.
function ct_inherited_thumbnail_id(PDO $pdo, array $post, array $featured, ?array $previous, int $actor): int {
    $sourceId = (int)($post['thumbnail_media_id'] ?? 0);
    $expected = (int)($featured['recoveredId'] ?? 0);
    if (!$expected && !$sourceId && ($previous['mode'] ?? '') === 'inherit'
        && ($previous['usage_slug'] !== null || $previous['title_override'] !== null
            || $previous['alt_override'] !== null || $previous['caption_override'] !== null)) {
        $expected = (int)($previous['usage_media_id'] ?? 0);
    }
    if (!$expected) return $sourceId;
    $actual = $sourceId ?: (function_exists('media_legacy_thumbnail_id')
        ? media_legacy_thumbnail_id($pdo, (string)($post['thumbnail'] ?? ''), $actor, true) : null);
    if ($expected !== $actual) throw new RuntimeException('Inherited thumbnail changed.', 409);
    return $actual;
}

function ct_save_featured_selection(PDO $pdo, int $postId, string $locale, array $candidate, int $actorId): void {
    $stmt = $pdo->prepare("INSERT INTO ct_post_featured_media
        (post_id, locale, role, mode, media_id, alt_override, caption_override, source_fingerprint, created_by, updated_by)
        VALUES (?, ?, 'featured', ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE mode = VALUES(mode), media_id = VALUES(media_id), alt_override = VALUES(alt_override),
            caption_override = VALUES(caption_override), source_fingerprint = VALUES(source_fingerprint), updated_by = VALUES(updated_by)");
    if (!$stmt->execute([$postId, $locale, $candidate['mode'], $candidate['mediaId'], $candidate['alt'], $candidate['caption'], $candidate['source_fingerprint'], $actorId, $actorId])) {
        throw new RuntimeException('Localized featured media save failed.');
    }
}

function ct_media_mutation_payload(PDO $pdo, array $fields, array $context, array $row, ?array $lockedState = null): array {
    $actorId = ct_current_user_id();
    $currentProfile = $lockedState !== null ? ($lockedState['profile'] ?? null) : ct_media_profile($pdo, (int)($row['id'] ?? 0));
    $hasProfileInput = array_key_exists('metadata_source_locale', $fields);
    $locale = trim((string)($hasProfileInput ? $fields['metadata_source_locale'] : ($currentProfile['metadata_source_locale'] ?? $context['content_locale'] ?? '')));
    $policy = trim((string)($fields['availability_policy'] ?? 'all'));
    $selected = $fields['available_locales'] ?? [];
    $selected = is_array($selected) ? array_values(array_unique(array_map('strval', $selected))) : [$selected];
    $selected = array_values(array_filter($selected, fn(string $item): bool => ct_media_locale_is_valid($pdo, $item)));
    if (!ct_media_locale_is_valid($pdo, $locale)) throw new InvalidArgumentException('Choose a valid source metadata language.');
    if ($hasProfileInput && (!in_array($policy, ['all', 'selected'], true) || ($policy === 'selected' && $selected === []))) {
        throw new InvalidArgumentException('Selected availability requires at least one locale.');
    }
    if (!$hasProfileInput && !$currentProfile) throw new InvalidArgumentException('Localized media profile is unavailable.');
    if ($hasProfileInput) {
        $profileState = trim((string)($fields['profile_state'] ?? ''));
        $expected = ct_media_profile_state($currentProfile, (array)($lockedState['available_locales'] ?? []));
        if (preg_match('/\A[a-f0-9]{64}\z/D', $profileState) !== 1 || !hash_equals($expected, $profileState)) {
            throw new RuntimeException('This media profile was changed by another editor. Reload before saving.');
        }
    }
    $payload = ['actor_id' => $actorId, 'old_source_locale' => $currentProfile['metadata_source_locale'] ?? null,
        'profile' => $hasProfileInput ? ['metadata_source_locale' => $locale, 'availability_policy' => $policy, 'available_locales' => $selected] : null];
    $translationLocale = trim((string)($fields['translation_locale'] ?? ''));
    if ($translationLocale !== '') {
        if (!ct_media_locale_is_valid($pdo, $translationLocale) || $translationLocale === $locale) throw new InvalidArgumentException('Choose a valid alternate metadata language.');
        $altMode = trim((string)($fields['alt_mode'] ?? 'inherit'));
        $status = trim((string)($fields['translation_status'] ?? 'draft'));
        $translationOperation = trim((string)($fields['translation_operation'] ?? 'save'));
        if (!in_array($altMode, ['inherit', 'text', 'decorative'], true) || !in_array($status, ['draft', 'published'], true)) throw new InvalidArgumentException('Invalid media translation state.');
        if (!in_array($translationOperation, ['save', 'delete'], true)) throw new InvalidArgumentException('Invalid media translation operation.');
        $currentTranslation = $lockedState['translations'][$translationLocale] ?? null;
        $translationState = trim((string)($fields['translation_state'] ?? ''));
        if (preg_match('/\A[a-f0-9]{64}\z/D', $translationState) !== 1
            || !hash_equals(ct_media_translation_state($currentTranslation), $translationState)) {
            throw new RuntimeException('This media translation was changed by another editor. Reload before saving.');
        }
        if ($translationOperation === 'delete') {
            $payload['translation'] = ['locale' => $translationLocale, 'operation' => 'delete'];
        } else {
            $nullable = static fn(string $key): ?string => !empty($fields[$key . '_set']) ? (string)($fields[$key] ?? '') : null;
            $alt = $altMode === 'text' ? (string)($fields['alt'] ?? '') : null;
            if ($status === 'published' && $altMode === 'text' && trim($alt) === '') throw new InvalidArgumentException('Translated alt text cannot be empty; use decorative for an intentional empty alt.');
            $payload['translation'] = [
                'locale' => $translationLocale, 'title' => $nullable('title'), 'alt' => $alt, 'alt_mode' => $altMode,
                'caption' => $nullable('caption'), 'credit' => $nullable('credit'), 'status' => $status, 'operation' => 'save',
            ];
        }
    }
    $aliasLocale = trim((string)($fields['media_alias_locale'] ?? ''));
    if ($aliasLocale !== '') {
        if (!ct_media_locale_is_valid($pdo, $aliasLocale)) throw new InvalidArgumentException('Choose a valid media URL language.');
        $currentAlias = $lockedState['aliases'][$aliasLocale] ?? null;
        $aliasState = trim((string)($fields['media_alias_state'] ?? ''));
        if (preg_match('/\A[a-f0-9]{64}\z/D', $aliasState) !== 1 || !hash_equals(ct_media_alias_state($currentAlias), $aliasState)) {
            throw new RuntimeException('This media URL was changed by another editor. Reload before saving.');
        }
        $customAlias = !empty($fields['media_alias_custom']);
        $slug = $customAlias ? ct_media_alias_slug((string)($fields['media_alias_slug'] ?? '')) : '';
        if (strlen($slug) > 191) throw new InvalidArgumentException('Media URL slug is too long.');
        $availableForAlias = $hasProfileInput
            ? ($policy === 'all' || in_array($aliasLocale, $selected, true))
            : ((string)($currentProfile['availability_policy'] ?? '') === 'all'
                || in_array($aliasLocale, (array)($lockedState['available_locales'] ?? []), true));
        if ($slug !== '' && !$availableForAlias) throw new InvalidArgumentException('Media URL aliases require media available in that language.');
        $sameLegacyAlias = is_array($currentAlias) && hash_equals((string)$currentAlias['slug'], $slug);
        if ($slug !== '' && !$sameLegacyAlias && media_public_file_descriptor($row) === null) {
            throw new InvalidArgumentException('Media URL aliases require a locally managed public image.');
        }
        $payload['alias'] = ['locale' => $aliasLocale, 'slug' => $slug, 'operation' => $slug === '' ? 'delete' : 'save'];
    }
    return $payload;
}

if (ct_localized_media_supported()) {
add_filter('media_picker_placement_only', static function (bool $only, array $context): bool {
    return $only || ct_media_placement_picker($context);
});

add_filter('media_admin_list_context', function (array $context, int $actorId, PDO $pdo): array {
    if (($context['surface'] ?? '') !== 'admin.media.list' || !ct_user_can_workspace($pdo, $actorId)) return $context;
    $locale = trim((string)($context['content_locale'] ?? ''));
    if (!ct_media_locale_is_valid($pdo, $locale)) $locale = ct_author_default_locale($pdo, $actorId);
    if (ct_media_locale_is_valid($pdo, $locale)) $context['content_locale'] = $locale;
    return $context;
}, 10, 3);

add_action('media_admin_list_filters', function (array $context, PDO $pdo): void {
    if (($context['surface'] ?? '') !== 'admin.media.list' || !ct_user_can_workspace($pdo)) return;
    $selected = ct_media_translation_context($pdo, $context);
    if ($selected === null) return;
    $presets = function_exists('content_locale_presets') ? content_locale_presets() : [];
    $selectedLabel = isset($presets[$selected]) ? __((string)$presets[$selected]) . ' (' . strtoupper($selected) . ')' : strtoupper($selected);
    echo '<div class="ct-content-list-language" title="' . htmlspecialchars(__('Language') . ': ' . $selectedLabel, ENT_QUOTES, 'UTF-8') . '">';
    if (function_exists('svg_ico')) echo svg_ico('globe');
    echo '<span class="ct-content-list-language-code" aria-hidden="true">' . htmlspecialchars(strtoupper($selected), ENT_QUOTES, 'UTF-8') . '</span>';
    echo '<span class="ct-content-list-language-chevron" aria-hidden="true">' . (function_exists('svg_ico') ? svg_ico('chevron-down') : '') . '</span>';
    echo '<label class="sr-only" for="ct-media-list-locale">' . htmlspecialchars(__('Language'), ENT_QUOTES, 'UTF-8') . '</label>';
    echo '<select class="inp ct-content-list-locale" id="ct-media-list-locale" name="media_content_locale" aria-label="' . htmlspecialchars(__('Language'), ENT_QUOTES, 'UTF-8') . '">';
    foreach (ct_content_locales($pdo) as $locale) {
        $label = isset($presets[$locale]) ? __((string)$presets[$locale]) . ' (' . strtoupper($locale) . ')' : strtoupper($locale);
        echo '<option value="' . htmlspecialchars($locale, ENT_QUOTES, 'UTF-8') . '"' . ($locale === $selected ? ' selected' : '') . '>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</option>';
    }
    echo '</select></div>';
}, 10, 2);

add_filter('media_admin_list_rows', function (array $rows, array $context, PDO $pdo): array {
    $locale = ct_media_translation_context($pdo, $context);
    if ($locale !== null) ct_prime_media_list_cache($pdo, $rows, $locale);
    return $rows;
}, 10, 3);

add_filter('media_mutation_metadata', function (array $metadata, string $operation, array $row, array $input, PDO $pdo): array {
    $context = (array)($metadata['context'] ?? []);
    $contextLocale = ct_media_translation_context($pdo, $context);
    $fields = $metadata['extension_input']['content-translation'] ?? null;
    if (ct_media_placement_picker($context)) {
        // The picker can create a source profile, never edit library data or
        // reserve a placement URL before the article transaction.
        if ($operation !== 'create' || $contextLocale === null) throw new RuntimeException('Invalid media placement operation.');
        $fields = [];
    }
    if (!is_array($fields)) {
        if ($contextLocale === null) return $metadata;
        $fields = [];
    }
    $actorId = ct_current_user_id();
    $permission = $operation === 'create' ? 'core.media.upload' : 'core.media.update';
    if (!ct_user_can_workspace($pdo, $actorId) || !user_can($pdo, $actorId, $permission, ['owner_id' => (int)($row['user_id'] ?? 0)])) {
        throw new RuntimeException('Localized media permission denied.');
    }
    if ($contextLocale !== null) {
        $contextProfile = $operation === 'create' ? null : ct_media_profile($pdo, (int)($row['id'] ?? 0));
        if ($operation === 'create' || $contextProfile === null) {
            // Existing, unclassified images predate localization. Viewing one in
            // another language must not reclassify its original metadata.
            $fields['metadata_source_locale'] = $operation === 'create' ? $contextLocale : content_default_locale();
            $fields['availability_policy'] = 'all';
            $fields['available_locales'] = [];
            $fields['profile_state'] = ct_media_profile_state(null, []);
        } else {
            foreach (['metadata_source_locale', 'availability_policy', 'available_locales', 'profile_state'] as $key) unset($fields[$key]);
        }
        $source = $contextProfile['metadata_source_locale'] ?? $fields['metadata_source_locale'];
        if ($operation === 'update' && $source !== $contextLocale) {
            $metadata['core_fields'] = [];
            foreach (['title', 'alt', 'caption', 'credit'] as $field) $metadata['core_fields'][$field] = (string)($row[$field] ?? '');
        }
    }
    $lockedState = null;
    if ($operation === 'update') {
        $targetLocale = trim((string)($fields['translation_locale'] ?? ''));
        $newSourceLocale = trim((string)($fields['metadata_source_locale'] ?? ''));
        $aliasLocale = trim((string)($fields['media_alias_locale'] ?? ''));
        $lockedState = ct_lock_media_extension_state($pdo, (int)$row['id'], [$targetLocale, $newSourceLocale, $aliasLocale]);
    }
    $payload = ct_media_mutation_payload($pdo, $fields, $context, $row, $lockedState);
    $grantLocales = is_array($payload['profile']) ? [$payload['profile']['metadata_source_locale']] : [];
    if ($contextLocale !== null) $grantLocales[] = $contextLocale;
    if (is_array($payload['profile']) && is_string($payload['old_source_locale']) && $payload['old_source_locale'] !== '') $grantLocales[] = $payload['old_source_locale'];
    if (is_array($payload['translation'] ?? null)) $grantLocales[] = $payload['translation']['locale'];
    if (is_array($payload['alias'] ?? null)) $grantLocales[] = $payload['alias']['locale'];
    foreach (array_unique($grantLocales) as $locale) {
        if (!ct_user_has_locale_edit_grant($pdo, $actorId, $locale, $pdo->inTransaction())) {
            throw new RuntimeException('Localized media language permission denied.');
        }
    }
    if (is_array($payload['profile']) && $payload['profile']['metadata_source_locale'] !== ($payload['old_source_locale'] ?? null)
        && isset($lockedState['translations'][$payload['profile']['metadata_source_locale']])) {
        throw new RuntimeException('The new source metadata language already has a media translation. Delete that translation first.');
    }
    if (($payload['alias']['operation'] ?? null) === 'save') {
        $suffix = $pdo->inTransaction() && in_array((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME), ['mysql', 'pgsql'], true) ? ' FOR UPDATE' : '';
        $owner = $pdo->prepare('SELECT media_id FROM ct_media_urls WHERE locale = ? AND slug = ? AND media_id <> ? LIMIT 1' . $suffix);
        $owner->execute([$payload['alias']['locale'], $payload['alias']['slug'], (int)($row['id'] ?? 0)]);
        if ($owner->fetchColumn()) throw new RuntimeException('This media URL slug is already in use for that language.');
    }
    $metadata['content_translation'] = $payload;
    return $metadata;
}, 10, 6);

add_action('resource_lifecycle_before_commit', function (array $event, ResourceLifecycleDatabase $database): void {
    if (($event['resource'] ?? '') !== 'media' || !in_array($event['operation'] ?? '', ['create', 'update'], true)) return;
    $payload = $event['metadata']['content_translation'] ?? null;
    if (!is_array($event['items'][0]['after'] ?? null)) return;
    $row = $event['items'][0]['after'];
    $mediaId = (int)($row['id'] ?? 0);
    $actorId = (int)($event['actor_id'] ?? 0);
    if (!is_array($payload)) {
        if (($event['operation'] ?? '') === 'update' && $mediaId > 0 && $actorId > 0) {
            $database->prepare('UPDATE ct_media_profiles SET source_fingerprint = ?, updated_by = ? WHERE media_id = ?')
                ->execute([ct_media_source_fingerprint($row), $actorId, $mediaId]);
        }
        return;
    }
    if ($mediaId <= 0 || $actorId <= 0 || $actorId !== (int)($payload['actor_id'] ?? 0)) throw new RuntimeException('Localized media actor state changed.');
    $fingerprint = ct_media_source_fingerprint($row);
    if (is_array($payload['profile'])) {
        $profile = $payload['profile'];
        $stmt = $database->prepare("INSERT INTO ct_media_profiles (media_id, metadata_source_locale, availability_policy, source_fingerprint, created_by, updated_by)
            VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE metadata_source_locale = VALUES(metadata_source_locale), availability_policy = VALUES(availability_policy), source_fingerprint = VALUES(source_fingerprint), updated_by = VALUES(updated_by)");
        $stmt->execute([$mediaId, $profile['metadata_source_locale'], $profile['availability_policy'], $fingerprint, $actorId, $actorId]);
        $database->prepare('DELETE FROM ct_media_available_locales WHERE media_id = ?')->execute([$mediaId]);
        if ($profile['availability_policy'] === 'selected') {
            $insert = $database->prepare('INSERT INTO ct_media_available_locales (media_id, locale) VALUES (?, ?)');
            foreach ($profile['available_locales'] as $locale) $insert->execute([$mediaId, $locale]);
        }
    } else {
        $database->prepare('UPDATE ct_media_profiles SET source_fingerprint = ?, updated_by = ? WHERE media_id = ?')->execute([$fingerprint, $actorId, $mediaId]);
    }
    if (is_array($payload['translation'] ?? null) && ($payload['translation']['operation'] ?? 'save') === 'delete') {
        $database->prepare('DELETE FROM ct_media_translations WHERE media_id = ? AND locale = ?')->execute([$mediaId, $payload['translation']['locale']]);
    } elseif (is_array($payload['translation'] ?? null)) {
        $translation = $payload['translation'];
        $stmt = $database->prepare("INSERT INTO ct_media_translations
            (media_id, locale, title, alt, alt_mode, caption, credit, status, source_fingerprint, created_by, updated_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE title = VALUES(title), alt = VALUES(alt), alt_mode = VALUES(alt_mode), caption = VALUES(caption), credit = VALUES(credit), status = VALUES(status), source_fingerprint = VALUES(source_fingerprint), updated_by = VALUES(updated_by)");
        $stmt->execute([$mediaId, $translation['locale'], $translation['title'], $translation['alt'], $translation['alt_mode'], $translation['caption'], $translation['credit'], $translation['status'], $fingerprint, $actorId, $actorId]);
    }
    if (is_array($payload['alias'] ?? null) && $payload['alias']['operation'] === 'delete') {
        $database->prepare('DELETE FROM ct_media_aliases WHERE media_id = ? AND locale = ?')->execute([$mediaId, $payload['alias']['locale']]);
    } elseif (is_array($payload['alias'] ?? null)) {
        ct_reserve_media_url($database, $mediaId, $payload['alias']['locale'], $payload['alias']['slug']);
        $aliasSql = (string)$database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? "INSERT INTO ct_media_aliases (media_id, locale, slug, created_by, updated_by) VALUES (?, ?, ?, ?, ?)
                ON CONFLICT(media_id, locale) DO UPDATE SET slug = excluded.slug, updated_by = excluded.updated_by"
            : "INSERT INTO ct_media_aliases (media_id, locale, slug, created_by, updated_by) VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE slug = VALUES(slug), updated_by = VALUES(updated_by)";
        $database->prepare($aliasSql)
            ->execute([$mediaId, $payload['alias']['locale'], $payload['alias']['slug'], $actorId, $actorId]);
    }
}, 10, 2);

add_filter('media_mutation_response', function (array $response, string $operation, array $row, array $context, PDO $pdo, array $metadata): array {
    $mediaId = (int)($row['id'] ?? $response['id'] ?? 0);
    if ($mediaId <= 0) return $response;

    $profile = ct_media_profile($pdo, $mediaId);
    $available = ct_media_available_locales($pdo, $mediaId);
    $translationLocale = trim((string)($metadata['content_translation']['translation']['locale'] ?? $context['content_locale'] ?? ''));
    if ($profile && $translationLocale === (string)$profile['metadata_source_locale']) $translationLocale = '';
    $tokens = [
        'profile_state' => ct_media_profile_state($profile, $available),
        'metadata_source_locale' => $profile['metadata_source_locale'] ?? null,
        'metadata_source_language' => $profile ? ct_media_locale_label((string)$profile['metadata_source_locale']) : null,
        'translation_locale' => $translationLocale !== '' ? $translationLocale : null,
        'translation_state' => $translationLocale !== '' ? ct_media_translation_state(ct_media_translation($pdo, $mediaId, $translationLocale)) : null,
        'media_alias_locale' => $context['content_locale'] ?? null,
        'media_alias_state' => isset($context['content_locale']) ? ct_media_alias_state(ct_media_alias($pdo, $mediaId, (string)$context['content_locale'])) : null,
    ];
    $response['extensions']['content_translation'] = $tokens;
    return $response;
}, 10, 6);

add_filter('media_admin_list_badges', function (array $badges, array $data, array $row, array $context, PDO $pdo): array {
    if (ct_media_translation_context($pdo, $context) === null) return $badges;
    $state = (string)($data['extensions']['content_translation']['state'] ?? '');
    $label = (string)($data['extensions']['content_translation']['state_label'] ?? '');
    if ($state !== '' && $label !== '') $badges[] = ['label' => $label, 'tone' => $state];
    return $badges;
}, 10, 5);

add_filter('media_data', function (array $data, array $row, array $context, PDO $pdo): array {
    $locale = trim((string)($context['content_locale'] ?? ''));
    $mediaId = (int)($row['id'] ?? 0);
    if ($locale === '' || $mediaId <= 0) return $data;
    $available = ct_media_is_available($pdo, $mediaId, $locale);
    $profile = ct_media_profile($pdo, $mediaId);
    $translation = $profile && !hash_equals((string)$profile['metadata_source_locale'], $locale)
        ? ct_media_translation($pdo, $mediaId, $locale) : null;
    $state = 'source_fallback';
    if (!$available) $state = 'unavailable';
    elseif ($profile && hash_equals((string)$profile['metadata_source_locale'], $locale)) $state = 'ready';
    elseif ($translation && !hash_equals((string)$translation['source_fingerprint'], ct_media_source_fingerprint($row))) $state = 'stale';
    elseif ($translation && (string)$translation['status'] === 'draft') $state = 'draft';
    elseif ($translation && (string)$translation['status'] === 'published') $state = 'ready';
    $labels = [
        'ready' => __('Ready'),
        'source_fallback' => __('Original metadata fallback'),
        'draft' => __('Draft metadata'),
        'stale' => __('Stale metadata'),
        'unavailable' => __('Unavailable'),
    ];
    $data['extensions']['content_translation'] = [
        'locale' => $locale,
        'locale_name' => ct_media_locale_label($locale),
        'available' => $available,
        'state' => $state,
        'state_label' => $labels[$state],
        'metadata_source_locale' => $profile['metadata_source_locale'] ?? null,
        'metadata_source_language' => $profile ? ct_media_locale_label((string)$profile['metadata_source_locale']) : null,
    ];
    $alias = ct_media_alias($pdo, $mediaId, $locale);
    if (ct_media_placement_picker($context)) {
        $sourceLocale = (string)($profile['metadata_source_locale'] ?? content_default_locale());
        $data['extensions']['content_translation']['metadata_source_locale'] = $sourceLocale;
        $data['extensions']['content_translation']['metadata_source_language'] = ct_media_locale_label($sourceLocale);
        if ($available && $sourceLocale !== $locale && ct_user_can_workspace($pdo)
            && ct_user_has_locale_edit_grant($pdo, ct_current_user_id(), $locale)) {
            $translated = [];
            if ($state === 'ready' && $translation) {
                foreach (['title', 'caption'] as $key) if ($translation[$key] !== null) $translated[] = $key;
                if ($translation['alt_mode'] !== 'inherit') $translated[] = 'alt';
            }
            $data['extensions']['content_translation']['translated'] = $translated;
            // Compare legacy HTML to the source only inside the authorized editor.
            // Never send unpublished or stale translation text to the picker.
            if ($context['field'] === 'content') {
                $data['extensions']['content_translation']['original'] = array_intersect_key($row, array_flip(['title','alt','caption']));
            }
        }
        $data['extensions']['content_translation']['can_alias'] = $available
            && user_can($pdo, ct_current_user_id(), 'core.media.update', ['owner_id' => (int)($row['user_id'] ?? 0)])
            && media_public_file_descriptor($row) !== null;
    }
    // Core validates the source thumbnail against its storage URL. The picker
    // still needs the preferred alias to display the effective public URL.
    $sourceThumbnail = ($context['surface'] ?? '') === 'admin.content.editor' && ($context['field'] ?? '') === 'featured';
    if ($available && $alias && (media_public_file_descriptor($row) !== null || ct_media_legacy_alias_redirect_url($row) !== null)) {
        $permalink = ct_media_alias_url($locale, (string)$alias['slug']);
        if (!$sourceThumbnail) $data['url'] = $permalink;
        if (!$sourceThumbnail || ct_media_placement_picker($context)) {
            $data['extensions']['content_translation']['slug'] = (string)$alias['slug'];
            $data['extensions']['content_translation']['permalink'] = $permalink;
        }
    }
    if (!$available) return $data;
    if ($profile && hash_equals((string)$profile['metadata_source_locale'], $locale)) return $data;
    if (!$translation || (string)$translation['status'] !== 'published') return $data;
    if (!hash_equals((string)$translation['source_fingerprint'], ct_media_source_fingerprint($row))) return $data;
    foreach (['title', 'caption', 'credit'] as $field) if ($translation[$field] !== null) $data[$field] = (string)$translation[$field];
    $data['alt'] = match ((string)$translation['alt_mode']) {
        'decorative' => '',
        'text' => (string)($translation['alt'] ?? ''),
        default => $data['alt'],
    };
    return $data;
}, 10, 4);

add_filter('featured_media', function ($featured, array $post, array $context, PDO $pdo) {
    $locale = trim((string)($context['content_locale'] ?? ''));
    $sourceLocale = function_exists('ct_post_source_locale') ? ct_post_source_locale($pdo, $post) : content_default_locale();
    if ($locale === '' || $locale === $sourceLocale) return $featured;
    $selection = ct_featured_selection($pdo, (int)($post['id'] ?? 0), $locale);
    if (!$selection || (string)$selection['mode'] === 'inherit') {
        $inheritedId = is_array($featured) ? (int)($featured['id'] ?? 0) : 0;
        // Only a saved local placement can project metadata on a URL-only source.
        if (!$inheritedId && is_array($featured) && empty($post['thumbnail_media_id']) && !empty($selection['usage_media_id'])
            && function_exists('media_unique_local_image') && ($featured['url'] ?? null) === ($post['thumbnail'] ?? '')) {
            $row = media_unique_local_image($pdo, $featured['url']);
            if ($row && (int)$row['id'] === (int)$selection['usage_media_id'] && media_thumbnail_file_matches($row, $featured['url'])) {
                if (!ct_media_is_available($pdo, (int)$row['id'], $locale)) return null;
                return media_filter_data($pdo, $row, $context, false);
            }
        }
        return $inheritedId > 0 && !ct_media_is_available($pdo, $inheritedId, $locale) ? null : $featured;
    }
    if ((string)$selection['mode'] === 'none') return null;
    $row = ct_media_public_row($pdo, (int)($selection['media_id'] ?? 0), $locale);
    if (!$row) return null;
    $resolved = media_filter_data($pdo, $row, $context, false);
    if ($selection['alt_override'] !== null) $resolved['alt'] = (string)$selection['alt_override'];
    if ($selection['caption_override'] !== null) $resolved['caption'] = (string)$selection['caption_override'];
    return $resolved;
}, 10, 4);

add_action('resource_lifecycle_before_mutation', function (array $event, ResourceLifecycleDatabase $database): void {
    if (($event['resource'] ?? '') !== 'media' || ($event['operation'] ?? '') !== 'purge') return;
    foreach ($event['items'] as $item) {
        $mediaId = (int)($item['id'] ?? 0);
        $used = $database->prepare('SELECT 1 FROM ct_media_usages u JOIN posts p ON p.id=u.post_id AND p.is_deleted=0
            LEFT JOIN post_translations t ON t.post_id=u.post_id AND t.locale=u.locale
            WHERE u.media_id=? AND ((u.locale=? AND p.status=\'published\') OR t.status=\'published\') LIMIT 1');
        $used->execute([$mediaId,content_default_locale()]);
        if ($used->fetchColumn()) throw new RuntimeException(__('Media is used in published content.'));
        $block = $database->prepare("SELECT 1 FROM ct_post_featured_media f
            INNER JOIN post_translations pt ON pt.post_id = f.post_id AND pt.locale = f.locale AND pt.status = 'published'
            INNER JOIN posts p ON p.id = f.post_id AND p.is_deleted = 0
            WHERE f.media_id = ? AND f.mode = 'media' LIMIT 1");
        $block->execute([$mediaId]);
        if ($block->fetchColumn()) throw new RuntimeException('Media is selected by a published localized representation.');
        $database->prepare("DELETE FROM ct_post_featured_media WHERE media_id = ? AND (
            NOT EXISTS (SELECT 1 FROM posts p WHERE p.id = ct_post_featured_media.post_id AND p.is_deleted = 0)
            OR NOT EXISTS (SELECT 1 FROM post_translations pt WHERE pt.post_id = ct_post_featured_media.post_id AND pt.locale = ct_post_featured_media.locale AND pt.status = 'published')
        )")->execute([$mediaId]);
        $database->prepare("DELETE FROM ct_post_featured_media WHERE mode = 'media' AND media_id IS NULL")->execute();
        $database->prepare('DELETE FROM ct_media_profiles WHERE media_id = ?')->execute([$mediaId]);
    }
}, 10, 2);

function ct_render_media_profile_fields(array $context, PDO $pdo, ?array $row = null): void {
    if (ct_media_placement_picker($context) || !ct_user_can_workspace($pdo)) return;
    $mediaId = (int)($row['id'] ?? 0);
    $profile = $mediaId > 0 ? ct_media_profile($pdo, $mediaId) : null;
    $contextLocale = ct_media_translation_context($pdo, $context);
    $sourceLocale = (string)($profile['metadata_source_locale'] ?? ($mediaId ? content_default_locale() : ($contextLocale ?? content_default_locale())));
    $requiredLocale = $contextLocale ?? $sourceLocale;
    if (!ct_user_has_locale_edit_grant($pdo, ct_current_user_id(), $requiredLocale)) return;
    $editableProfileLocales = array_values(array_filter(ct_content_locales($pdo), fn(string $locale): bool => ct_user_has_locale_edit_grant($pdo, ct_current_user_id(), $locale)));
    $policy = (string)($profile['availability_policy'] ?? 'all');
    $selected = $mediaId > 0 ? ct_media_available_locales($pdo, $mediaId) : [];
    $controlId = 'ct-media-profile-' . $mediaId;
    echo '<fieldset class="ct-media-fields ct-media-localized-editor" id="' . $controlId . '"><legend>' . htmlspecialchars(__('Localized media'), ENT_QUOTES) . '</legend>';
    if ($contextLocale !== null) {
        $alias = $mediaId > 0 ? ct_media_alias($pdo, $mediaId, $contextLocale) : null;
        $customAlias = trim((string)($alias['slug'] ?? '')) !== '';
        $aliasToggleId = $controlId . '-alias-custom';
        $aliasSlugId = $controlId . '-alias-slug';
        if ($profile === null) {
            echo '<input type="hidden" name="media_extension[content-translation][profile_state]" value="' . ct_media_profile_state(null, []) . '" data-unsaved-guard-ignore>';
            echo '<input type="hidden" name="media_extension[content-translation][metadata_source_locale]" value="' . htmlspecialchars($sourceLocale, ENT_QUOTES) . '">';
            echo '<input type="hidden" name="media_extension[content-translation][availability_policy]" value="all">';
        }
        if ($mediaId) echo '<details><summary>' . htmlspecialchars(__('Metadata language'), ENT_QUOTES) . ' · ' . htmlspecialchars(ct_media_locale_label($contextLocale), ENT_QUOTES) . '</summary>';
        echo '<div class="ct-media-profile-grid"><div><strong>' . htmlspecialchars(__('Metadata language'), ENT_QUOTES) . '</strong><div class="ct-readonly">' . htmlspecialchars(ct_media_locale_label($contextLocale), ENT_QUOTES) . '</div></div>';
        echo '<div><strong>' . htmlspecialchars(__('Original metadata language'), ENT_QUOTES) . '</strong><div class="ct-readonly">' . htmlspecialchars(ct_media_locale_label($sourceLocale), ENT_QUOTES) . '</div></div></div>';
        echo '<p class="muted">' . htmlspecialchars($mediaId > 0
            ? __('This pane is locked to the content language. One media file can serve every language; translate only its metadata here.')
            : __('Add the original metadata in this content language. One uploaded file can serve every language.'), ENT_QUOTES) . '</p>';
        if ($mediaId) echo '</details>';
        echo '<input type="hidden" name="media_extension[content-translation][media_alias_locale]" value="' . htmlspecialchars($contextLocale, ENT_QUOTES) . '">';
        echo '<input type="hidden" name="media_extension[content-translation][media_alias_state]" value="' . ct_media_alias_state($alias) . '" data-unsaved-guard-ignore>';
        echo '<label class="ct-check" for="' . $aliasToggleId . '"><input id="' . $aliasToggleId . '" type="checkbox" name="media_extension[content-translation][media_alias_custom]" value="1"' . ($customAlias ? ' checked' : '') . '> ' . htmlspecialchars(__('Use custom image URL slug'), ENT_QUOTES) . '</label>';
        echo '<label for="' . $aliasSlugId . '">' . htmlspecialchars(__('Image URL slug'), ENT_QUOTES) . '<input id="' . $aliasSlugId . '" type="text" name="media_extension[content-translation][media_alias_slug]" value="' . htmlspecialchars((string)($alias['slug'] ?? ''), ENT_QUOTES) . '" maxlength="191" pattern="[a-z0-9_\-]*" placeholder="campus-library"' . ($customAlias ? '' : ' disabled') . '></label>';
        if (!$mediaId) echo '<p class="muted">' . htmlspecialchars(__('Disabled uses the original image URL. Enabled creates a language-specific URL for the same media file.'), ENT_QUOTES) . '</p>';
        if (!$mediaId) echo '<script>(function(){var toggle=document.getElementById(' . json_encode($aliasToggleId) . '),slug=document.getElementById(' . json_encode($aliasSlugId) . ');if(!toggle||!slug)return;function sync(){slug.disabled=!toggle.checked;if(toggle.checked)slug.focus()}toggle.addEventListener("change",sync);sync()})()</script>';
        if ($mediaId > 0) echo '<div class="ct-media-metadata-slot" id="ct-media-translation-' . $mediaId . '-slot"></div>';
        echo '</fieldset>';
        return;
    }
    echo '<input type="hidden" name="media_extension[content-translation][profile_state]" value="' . ct_media_profile_state($profile, $selected) . '" data-unsaved-guard-ignore>';
    echo '<div class="ct-media-profile-grid"><label>' . htmlspecialchars(__('Original metadata language'), ENT_QUOTES) . '<select id="' . $controlId . '-source-locale" name="media_extension[content-translation][metadata_source_locale]">';
    foreach ($editableProfileLocales as $locale) echo '<option value="' . htmlspecialchars($locale, ENT_QUOTES) . '"' . ($sourceLocale === $locale ? ' selected' : '') . '>' . htmlspecialchars(ct_media_locale_label($locale), ENT_QUOTES) . '</option>';
    echo '</select></label>';
    echo '<label>' . htmlspecialchars(__('Availability'), ENT_QUOTES) . '<select id="' . $controlId . '-policy" name="media_extension[content-translation][availability_policy]"><option value="all"' . ($policy === 'all' ? ' selected' : '') . '>' . htmlspecialchars(__('All locales'), ENT_QUOTES) . '</option><option value="selected"' . ($policy === 'selected' ? ' selected' : '') . '>' . htmlspecialchars(__('Selected locales'), ENT_QUOTES) . '</option></select></label></div>';
    echo '<p class="muted">' . htmlspecialchars(__('All locales keeps every language selected. Choose Selected locales to customize availability.'), ENT_QUOTES) . '</p>';
    echo '<div class="ct-media-locales" id="' . $controlId . '-locales">';
    foreach (ct_content_locales($pdo) as $locale) echo '<label><input type="checkbox" name="media_extension[content-translation][available_locales][]" value="' . htmlspecialchars($locale, ENT_QUOTES) . '"' . ($policy === 'all' || in_array($locale, $selected, true) ? ' checked' : '') . ($policy === 'all' ? ' disabled' : '') . '> ' . htmlspecialchars(ct_media_locale_label($locale), ENT_QUOTES) . '</label>';
    echo '</div>';
    if ($mediaId > 0) {
        $editorLocales = $editableProfileLocales;
        $target = trim((string)($context['content_locale'] ?? ''));
        if (!in_array($target, $editorLocales, true)) $target = $sourceLocale;
        echo '<div class="ct-media-language-editor"><label>' . htmlspecialchars(__('Metadata language'), ENT_QUOTES) . '<select id="ct-media-translation-' . $mediaId . '-locale">';
        foreach ($editorLocales as $locale) {
            $label = ct_media_locale_label($locale) . ($locale === $sourceLocale ? ' (' . __('Original') . ')' : '');
            echo '<option value="' . htmlspecialchars($locale, ENT_QUOTES) . '"' . ($target === $locale ? ' selected' : '') . '>' . htmlspecialchars($label, ENT_QUOTES) . '</option>';
        }
        echo '</select></label><p class="muted">' . htmlspecialchars(__('The fields below show the selected language. Save before editing another translation.'), ENT_QUOTES) . '</p></div>';
        echo '<div class="ct-media-metadata-slot" id="ct-media-translation-' . $mediaId . '-slot"></div>';
    }
    echo '</fieldset>';
    if ($mediaId > 0) return;
    echo '<script>(function(){var policy=document.getElementById(' . json_encode($controlId . '-policy') . '),box=document.getElementById(' . json_encode($controlId . '-locales') . ');if(!policy||!box)return;var inputs=Array.from(box.querySelectorAll("input[type=checkbox]")),selected=new Set(inputs.filter(function(input){return input.checked}).map(function(input){return input.value}));function render(){var all=policy.value==="all";inputs.forEach(function(input){input.disabled=all;input.checked=all||selected.has(input.value)});box.classList.toggle("is-muted",all)}box.addEventListener("change",function(event){if(event.target&&event.target.matches("input[type=checkbox]")){if(event.target.checked)selected.add(event.target.value);else selected.delete(event.target.value)}});policy.addEventListener("change",function(){if(policy.value==="all")selected=new Set(inputs.filter(function(input){return input.checked}).map(function(input){return input.value}));render()});render()})()</script>';
}

add_action('media_admin_upload_fields', function (array $context, PDO $pdo): void { ct_render_media_profile_fields($context, $pdo); }, 10, 2);
add_action('media_admin_detail_before_fields', function (array $row, array $data, array $context, PDO $pdo): void { ct_render_media_profile_fields($context, $pdo, $row); }, 10, 4);
require_once __DIR__ . '/media-detail.php';
}
