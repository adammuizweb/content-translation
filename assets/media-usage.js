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

  function configure({ pane, media, draft, editing, url }, featured) {
    const slug = pane.elements.ct_slug;
    if (!slug) return;
    const translation = media.extensions?.content_translation;
    const canAlias = translation?.can_alias === true;
    const upload = media.uploadDraft;
    const duplicate = upload?.duplicate === true;
    // A re-upload is a selection of the existing asset. Ignore the incoming
    // filename and strip only the storage suffix added by Core on upload.
    const storedName = String(media.filename || '').replace(/-[a-f0-9]{8}(?=\.[^.]+$)/i, '');
    const suggestion = duplicate ? null : uploadSuggestion(upload?.name);
    if (suggestion) pane.elements.title.value = suggestion.title;
    else if (upload && !duplicate && media.title === upload.name) pane.elements.title.value = '';
    const base = slug.dataset.base.replace(/\/+$/, '/');
    const original = editing && draft.src?.startsWith(base) ? draft.src.slice(base.length).replace(/\/$/, '') : '';
    const inlineAlias = /^[a-z0-9_-]+$/.test(original) ? original : '';
    // A thumbnail may use the library permalink or just its original file URL.
    // Display that default without turning it into a post-specific alias.
    const preferred = translation?.slug || '';
    const fileStem = featured && editing && canAlias && !preferred
      ? imageSlug((url.split('/').pop() || media.filename || '').replace(/\.[^.]+$/, '')) : '';
    const inherited = featured ? preferred || fileStem : editing ? inlineAlias : preferred;
    const fallbackUrl = featured && preferred ? translation.permalink : url;
    const automatic = duplicate ? preferred || uploadSuggestion(storedName)?.slug : suggestion?.slug;
    slug.value = editing ? draft.slug || inherited : automatic || preferred;
    slug.disabled = !canAlias;
    slug.closest('label').hidden = !canAlias;
    const value = () => {
      if (!canAlias) return editing ? draft.slug || '' : '';
      const current = imageSlug(slug.value);
      return !draft.slug && current === inherited ? '' : current;
    };
    slug.oninput = () => {
      const current = value();
      pane.querySelector('[data-ct-url]').textContent = current ? base + current + '/' : fallbackUrl;
    };
    slug.oninput();
    return () => ({ slug: value() });
  }

  document.addEventListener('jyavani:media:prepare', event => {
    const form = event.target;
    const storage = form.querySelector('[data-featured-placement]');
    const { context, edit } = event.detail;
    if (!storage || !['admin.content.translation','admin.content.editor'].includes(context.surface)
        || !['post','page'].includes(context.consumer) || !['content','featured'].includes(context.field)) return;
    context.content_locale = form.elements.ct_usage_locale.value;
    context.selection_mode = 'review';
    if (edit && context.field === 'featured') {
      for (const field of fields) {
        const name = 'featured_' + field + '_override';
        if (form.elements[name + '_enabled'].value === '1') edit[field] = form.elements[name].value;
      }
    }
    event.detail.placement = {
      configure: options => configure(options, context.field === 'featured'),
      validate: media => media.extensions?.content_translation?.available === false ? storage.dataset.unavailable : ''
    };
  });

  document.addEventListener('jyavani:media:featured', event => {
    const form = event.target;
    if (!form.querySelector('[data-featured-placement]')) return;
    const media = event.detail;
    for (const field of fields) {
      const name = 'featured_' + field + '_override';
      const value = field === 'slug' ? media.placement?.slug : media[field];
      form.elements[name + '_enabled'].value = media.placement && (field !== 'slug' || value) ? '1' : '0';
      form.elements[name].value = value || '';
      form.elements[name].dispatchEvent(new Event('input', { bubbles: true }));
    }
  });
})();
