(() => {
  'use strict';
  if (customElements.get('ct-media-detail')) return;

  const key = field => `media_extension[content-translation][${field}]`;
  const optional = ['title', 'caption', 'credit'];
  const names = ['title', 'alt', 'caption', 'credit'];

  function mount(form, config, signal) {
    const { id, labels, translations, emptyState } = config;
    const slot = form.querySelector('.ct-media-metadata-slot');
    const controls = form.querySelector('.ct-media-translation-controls');
    const field = name => form.elements.namedItem(name);
    if (!slot || !controls || Number(field('id')?.value) !== id || !names.every(field)) return;
    const on = (node, type, callback) => node?.addEventListener(type, callback, { signal });
    const profile = form.querySelector('.ct-media-localized-editor');
    const sourceSelect = profile.querySelector('select[name$="[metadata_source_locale]"]');
    const localeSelect = profile.querySelector('.ct-media-language-editor select');
    const status = field('ct_translation_status');
    const altMode = field('ct_alt_mode');
    const operation = field('ct_translation_operation');
    const remove = controls.querySelector('[data-ct-delete]');
    const removal = controls.querySelector('[data-ct-delete-options]');
    const note = controls.querySelector('[data-ct-delete-note]');
    const defaultNote = note.textContent;
    const uiFields = Array.from(controls.querySelectorAll('[name]'));
    const toggle = name => field(`ct_${name}_set`);
    let source = config.source;
    let current = config.locale || localeSelect?.value || source;
    const original = {};
    for (const name of names) {
      const input = field(name);
      // Core renders the selected language before this element connects. The
      // original is still needed for inheritance, locale changes and saves.
      original[name] = config.sourceValues ? (config.sourceValues[name] ?? '') : input.value;
      let group = input.closest('[data-media-field], .mdlib-field');
      if (!group) {
        // Earlier full-page forms have sibling labels instead of field groups.
        group = document.createElement('div');
        const label = input.labels[0];
        if (label) group.append(label);
        group.append(input);
      }
      // Keep each translation switch next to the field it enables.
      const choice = name === 'alt' ? altMode : toggle(name);
      group.classList.add('ct-media-field');
      group.insertBefore(choice.closest('label'), input);
      slot.append(group);
    }
    slot.append(controls);

    const aliasToggle = field(key('media_alias_custom'));
    const slug = field(key('media_alias_slug'));
    on(aliasToggle, 'change', () => {
      slug.disabled = !aliasToggle.checked;
      if (!slug.disabled) slug.focus();
    });
    const policy = field(key('availability_policy'));
    const locales = profile.querySelector('.ct-media-locales');
    if (locales) {
      const inputs = Array.from(locales.querySelectorAll('input'));
      const checked = () => new Set(inputs.filter(i => i.checked).map(i => i.value));
      let selected = checked();
      on(locales, 'change', () => { selected = checked(); });
      on(policy, 'change', () => {
        const all = policy.value === 'all';
        for (const input of inputs) {
          input.disabled = all;
          input.checked = all || selected.has(input.value);
        }
        locales.classList.toggle('is-muted', all);
      });
    }

    function capture() {
      if (current === source) {
        for (const name of names) original[name] = field(name).value;
        return;
      }
      const row = translations[current];
      for (const name of optional) row[name] = toggle(name).checked ? field(name).value : null;
      row.alt_mode = altMode.value;
      if (row.alt_mode === 'text') row.alt = field('alt').value;
      row.status = status.value;
      row.operation = operation.value;
    }
    function renderAlt() {
      const mode = altMode.value;
      const input = field('alt');
      input.disabled = mode !== 'text';
      input.value = current === source || mode === 'inherit' ? original.alt
        : mode === 'decorative' ? '' : translations[current].alt ?? '';
    }
    function render() {
      const isSource = current === source;
      const row = isSource ? {} : (translations[current] ??= { state: emptyState });
      controls.hidden = isSource;
      for (const choice of [altMode, ...optional.map(toggle)]) choice.closest('label').hidden = isSource;
      for (const name of optional) {
        const hasValue = row[name] != null;
        toggle(name).checked = hasValue;
        field(name).value = row[name] ?? original[name];
        field(name).disabled = !isSource && !hasValue;
      }
      altMode.value = isSource ? 'text' : row.alt_mode || 'inherit';
      renderAlt();
      status.value = row.status || 'draft';
      operation.value = row.operation || 'save';
      remove.hidden = isSource || row.state === emptyState;
      if (removal) {
        removal.hidden = remove.hidden;
        removal.open = operation.value === 'delete';
      }
      remove.disabled = operation.value === 'delete';
      note.textContent = remove.disabled ? config.pendingDelete : defaultNote;
    }
    on(localeSelect, 'change', () => {
      capture();
      current = localeSelect.value;
      render();
    });
    on(sourceSelect, 'change', () => {
      capture();
      source = current = sourceSelect.value;
      for (const option of localeSelect.options) {
        option.textContent = labels[option.value] + (option.value === source ? ` (${config.original})` : '');
      }
      localeSelect.value = source;
      render();
    });
    for (const name of optional) {
      on(toggle(name), 'change', () => {
        const input = field(name);
        input.disabled = !toggle(name).checked;
        if (input.disabled) {
          translations[current][name] = input.value;
          input.value = original[name];
        } else {
          input.value = translations[current][name] ?? original[name];
          input.focus();
        }
      });
    }
    on(field('alt'), 'input', () => {
      if (current !== source && altMode.value === 'text') translations[current].alt = field('alt').value;
    });
    on(altMode, 'change', () => {
      renderAlt();
      if (!field('alt').disabled) field('alt').focus();
    });
    on(remove, 'click', () => {
      operation.value = 'delete';
      note.textContent = config.pendingDelete;
      remove.disabled = true;
      operation.dispatchEvent(new Event('change', { bubbles: true }));
    });

    on(form, 'formdata', event => {
      capture();
      const data = event.formData;
      for (const control of uiFields) data.delete(control.name);
      // Always send the original values in Core's fields, even for disabled inputs.
      for (const name of names) data.set(name, original[name]);
      if (current === source) return;
      const row = translations[current];
      data.set(key('translation_locale'), current);
      data.set(key('translation_state'), row.state);
      data.set(key('translation_operation'), row.operation);
      if (row.operation === 'delete') return;
      for (const name of optional) {
        if (row[name] == null) continue;
        data.set(key(name + '_set'), '1');
        data.set(key(name), row[name]);
      }
      data.set(key('alt_mode'), row.alt_mode);
      if (row.alt_mode === 'text') data.set(key('alt'), row.alt);
      data.set(key('translation_status'), row.status);
    });

    function saved({ detail }) {
      const tokens = detail?.extensions?.content_translation;
      if (!tokens || Number(detail.id ?? detail.media?.id) !== id) return;
      for (const name of ['profile_state', 'media_alias_state']) {
        if (tokens[name] && field(key(name))) field(key(name)).value = tokens[name];
      }
      const locale = tokens.translation_locale;
      if (!locale || !tokens.translation_state || !translations[locale]) return;
      if (tokens.translation_state === emptyState) {
        translations[locale] = { state: emptyState };
        if (current === locale && operation.value === 'delete') {
          const guard = window.ADIWIRA?.unsavedGuard;
          const dirty = guard?.isDirty(form);
          render();
          if (!dirty) guard?.markSaved(null, null, form);
        }
      } else {
        translations[locale].state = tokens.translation_state;
        if (current === locale) {
          remove.hidden = false;
          if (removal) removal.hidden = false;
        }
      }
    }
    if (form.dataset.mediaDetail === 'library') on(form, 'jyavani:media:saved', saved);
    else on(document, 'media:updated', saved);
    render();
    const guard = window.ADIWIRA?.unsavedGuard;
    guard?.register(form);
    guard?.markSaved(null, null, form);
  }

  // Works for both AJAX fragments and direct HTML. Closing the modal releases all listeners.
  customElements.define('ct-media-detail', class extends HTMLElement {
    connectedCallback() {
      queueMicrotask(() => {
        if (!this.isConnected || this.events) return;
        const form = this.closest('form');
        if (!form || form.hasAttribute('data-media-placement')) return;
        this.events = new AbortController();
        mount(form, JSON.parse(this.dataset.config), this.events.signal);
      });
    }
    disconnectedCallback() {
      this.events?.abort();
      this.events = null;
    }
  });
})();
