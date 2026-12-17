(function () {
  'use strict';
  if (window.ctMediaUsageBound) return;
  window.ctMediaUsageBound = true;
  const fields = ['title', 'alt', 'caption', 'slug'];

  function imageSlug(value) {
    return value.normalize('NFKD').replace(/\p{M}/gu, '').toLowerCase()
      .replace(/[^a-z0-9_]+/g, '-').slice(0, 191).replace(/^[-_]+|[-_]+$/g, '');
  }

  function uploadSuggestion(name) {
    const stem = String(name || '').split(/[\\/]/).pop().replace(/\.[^.]+$/, '').trim();
    const words = stem.replace(/[-_.\s]+/g, ' ').trim();
    if (/^(?:img|dsc\w*|pxl|photo|image|picture|screenshot|screen shot|whatsapp|untitled|download|capture|camera|snapchat|file|scan)(?:\d|\s|$)/i.test(words)
        || !/\p{L}{2,}/u.test(words) || /[a-f0-9]{12,}/i.test(words)) return null;
    return { title: words.replace(/(^| )\p{L}/gu, letter => letter.toUpperCase()), slug: imageSlug(words) };
  }

  // The bit mask records edits per field, not just that the picker was opened.
  const bits = { title: 1, alt: 2, caption: 4 };

  function fallbackReason(notice, info) {
    const state = ['draft', 'stale'].includes(info.state) ? info.state : 'missing';
    let source = info.metadata_source_language || info.metadata_source_locale.toUpperCase();
    let target = info.locale_name || info.locale.toUpperCase();
    try {
      const names = new Intl.DisplayNames(document.documentElement.lang || 'en', { type: 'language', fallback: 'none' });
      source = names.of(info.metadata_source_locale) || source;
      target = names.of(info.locale) || target;
    } catch (_) { /* Keep the server labels for custom locales and older browsers. */ }
    return notice.dataset[state].replace('{source}', source).replace('{target}', target);
  }

  function originHint(label, code, reason) {
    const hint = document.createElement('span');
    hint.className = 'ct-origin-hint';
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'ct-field-origin is-original';
    button.textContent = code;
    const tip = document.createElement('span');
    tip.id = `${label.htmlFor}-origin`;
    tip.setAttribute('role', 'tooltip');
    tip.textContent = reason;
    button.setAttribute('aria-describedby', tip.id);
    button.onclick = () => { button.focus({ preventScroll: true }); hint.classList.remove('is-dismissed'); };
    button.onfocus = hint.onmouseenter = () => hint.classList.remove('is-dismissed');
    button.onkeydown = event => {
      if (event.key !== 'Escape' || hint.classList.contains('is-dismissed')) return;
      event.stopPropagation();
      hint.classList.add('is-dismissed');
    };
    hint.append(button, tip);
    label.after(hint);
    return hint;
  }

  function resolveText(pane, media, edit, featured, suggestion) {
    const info = media.extensions?.content_translation;
    const notice = pane.querySelector('[data-ct-origin]');
    const original = info?.original || {};
    const source = info?.metadata_source_locale;
    const fallback = source && source !== info.locale;
    const initial = {};
    let custom = 0;
    const inherited = new Set();
    const preserve = [];
    const overrides = edit?.overrides;
    const marked = /^[0-7]$/.test(overrides ?? '');
    for (const [name, bit] of Object.entries(bits)) {
      const control = pane.elements[name];
      const localized = info?.translated?.includes(name);
      const saved = edit?.[name];
      const copied = saved === original[name] || (name === 'alt' && !original.alt && saved === original.title);
      const hasValue = saved != null && (saved !== '' || (name === 'alt' && edit.hasAlt));
      // Old images do not record intent. Keep distinct text and explicit empty
      // alt; a verbatim source copy can give way to a published translation.
      const local = featured ? saved != null : marked ? Boolean(Number(overrides) & bit)
        : hasValue && (saved === '' || (saved !== media[name] && (!copied || !localized)));
      if (local) custom |= bit;
      const value = local ? saved : media[name];
      control.value = name === 'title' && suggestion ? suggestion.title : value ?? '';
      initial[name] = control.value;
      if (edit && !featured && !local && !localized && !hasValue) preserve.push(name);
      if (fallback && !localized && (!local || (copied && !marked)) && control.value && !(name === 'title' && suggestion)) inherited.add(name);
    }
    const changed = name => pane.elements[name].value !== initial[name];
    const reason = inherited.size ? fallbackReason(notice, info) : '';
    const origins = {};
    for (const name of Object.keys(bits)) {
      const label = pane.querySelector(`[data-media-field="${name}"] label`);
      const badge = document.createElement('span');
      badge.className = 'ct-field-origin';
      origins[name] = { label: label.textContent.trim(), badge,
        hint: inherited.has(name) ? originHint(label, source.toUpperCase(), reason) : null };
      badge.textContent = notice.dataset.local;
      label.append(badge);
    }
    function update() {
      const affected = [];
      for (const [name, bit] of Object.entries(bits)) {
        const local = changed(name) || Boolean(custom & bit);
        const { label, badge, hint } = origins[name];
        const fromSource = hint && !changed(name);
        if (fromSource) affected.push(label);
        if (hint) hint.hidden = !fromSource;
        badge.hidden = !local || fromSource;
      }
      const message = affected.length ? `${affected.join(', ')}: ${reason}` : '';
      notice.hidden = !message;
      if (notice.textContent !== message) notice.textContent = message;
    }
    pane.oninput = update;
    update();
    return () => {
      let result = custom;
      for (const [name, bit] of Object.entries(bits)) {
        if (changed(name) || (name === 'title' && suggestion)) result |= bit;
      }
      return { overrides: result, preserve: preserve.filter(name => !changed(name)) };
    };
  }

  function configure({ pane, media, draft, edit, editing, url }, featured) {
    const slug = pane.elements.ct_slug;
    if (!slug) return;
    pane.querySelectorAll('.ct-origin-hint, .ct-field-origin').forEach(node => node.remove());
    const translation = media.extensions?.content_translation;
    const canAlias = translation?.can_alias === true;
    const upload = media.uploadDraft;
    const duplicate = upload?.duplicate === true;
    // A re-upload is a selection of the existing asset. Ignore the incoming
    // filename and strip only the storage suffix added by Core on upload.
    const storedName = String(media.filename || '').replace(/-[a-f0-9]{8}(?=\.[^.]+$)/i, '');
    const suggestion = duplicate ? null : uploadSuggestion(upload?.name);
    const readText = resolveText(pane, media, edit, featured, suggestion);
    if (upload && !duplicate && !suggestion && media.title === upload.name) pane.elements.title.value = '';
    const base = slug.dataset.base.replace(/\/+$/, '/');
    const original = editing && draft.src?.startsWith(base) ? draft.src.slice(base.length).replace(/\/$/, '') : '';
    const inlineAlias = /^[a-z0-9_-]+$/.test(original) ? original : '';
    // A thumbnail may use the library permalink or just its original file URL.
    // Display that default without turning it into a post-specific alias.
    const preferred = translation?.slug || '';
    const fileStem = imageSlug(String(storedName || url.split('/').pop() || '').replace(/\.[^.]+$/, ''));
    const inherited = inlineAlias || preferred || fileStem;
    const fallbackUrl = featured && preferred ? translation.permalink : url;
    // A separate copy may have the same name as an already reserved URL.
    // Show the file stem but keep its own file URL unless the author changes it.
    const automatic = upload?.copy ? '' : duplicate && !preferred ? uploadSuggestion(storedName)?.slug : suggestion?.slug;
    slug.value = editing ? draft.slug || inherited : automatic || inherited;
    slug.disabled = !canAlias;
    slug.closest('label').hidden = !canAlias;
    const fileBadge = document.createElement('span');
    fileBadge.className = 'ct-field-origin';
    fileBadge.textContent = pane.querySelector('[data-ct-origin]').dataset.filename;
    slug.before(fileBadge);
    const value = () => {
      if (!canAlias) return editing ? draft.slug || '' : '';
      const current = imageSlug(slug.value);
      return !draft.slug && current === inherited && !automatic ? '' : current;
    };
    slug.oninput = () => {
      const current = value();
      fileBadge.hidden = !!current || !!preferred || !!inlineAlias || !slug.value;
      pane.querySelector('[data-ct-url]').textContent = current ? base + current + '/' : fallbackUrl;
    };
    slug.oninput();
    return () => ({ slug: value(), ...readText() });
  }

  document.addEventListener('jyavani:media:prepare', event => {
    const form = event.target;
    const storage = form.querySelector('[data-featured-placement]');
    const { context, edit } = event.detail;
    if (!storage || !['admin.content.translation','admin.content.editor'].includes(context.surface)
        || !['post','page'].includes(context.consumer) || !['content','featured'].includes(context.field)) return;
    context.content_locale = form.elements.ct_usage_locale.value;
    context.selection_mode = 'review';
    if (edit && context.field === 'featured' && Number(storage.dataset.mediaId) === Number(edit.id)) {
      for (const field of fields) {
        const name = 'featured_' + field + '_override';
        if (form.elements[name + '_enabled'].value === '1') edit[field] = form.elements[name].value;
      }
    }
    event.detail.placement = {
      configure: options => configure(options, context.field === 'featured'),
      libraryFields: ({ pane, media, placement }) => {
        const slug = pane.elements.ct_slug;
        if (!slug || slug.disabled) return {};
        const preferred = media.extensions?.content_translation?.slug || '';
        const value = imageSlug(slug.value);
        if (value === preferred || (!preferred && !placement.slug)) return {};
        return { 'media_extension[content-translation][slug]': value };
      },
      validate: media => media.extensions?.content_translation?.available === false ? storage.dataset.unavailable : ''
    };
  });

  document.addEventListener('jyavani:media:featured', event => {
    const form = event.target;
    const storage = form.querySelector('[data-featured-placement]');
    if (!storage) return;
    const media = event.detail;
    storage.dataset.mediaId = String(media.id || '');
    for (const field of fields) {
      const name = 'featured_' + field + '_override';
      const value = field === 'slug' ? media.placement?.slug : media[field];
      const enabled = media.placement && (field === 'slug' ? !!value : (media.placement.overrides & bits[field]) !== 0);
      form.elements[name + '_enabled'].value = enabled ? '1' : '0';
      form.elements[name].value = enabled ? value || '' : '';
      form.elements[name].dispatchEvent(new Event('input', { bubbles: true }));
    }
  });
})();
