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

  function review(template, media, editing = false) {
    if (!media?.id || !media.url) return media;
    if (media.extensions?.content_translation?.available === false) {
      window.alert(template.dataset.unavailable);
      return null;
    }
    if (!editing && (media.visibility !== 'public' || media.storage_disk !== 'public' || media.access_scope !== 'public')) return media;
    const dialog = document.createElement('dialog');
    dialog.className = 'ct-placement-dialog';
    const form = document.createElement('form');
    form.append(template.content.cloneNode(true));
    const inputs = form.elements;
    const image = form.querySelector('img');
    const url = media.protected_url || media.url;
    image.src = url;
    const draft = media.uploadDraft;
    const suggestion = uploadSuggestion(draft?.name);
    const canAlias = editing || media.extensions?.content_translation?.can_alias === true;
    inputs.title.value = suggestion?.title || (draft && media.title === draft.name ? '' : media.title || '');
    inputs.alt.value = media.alt || '';
    inputs.caption.value = media.caption || '';
    inputs.slug.value = editing ? media.slug || '' : draft?.slug || (canAlias ? suggestion?.slug || '' : '');
    inputs.slug.disabled = !canAlias;
    inputs.slug.closest('label').hidden = !canAlias;
    function refresh() {
      const slug = canAlias && imageSlug(inputs.slug.value);
      form.querySelector('output').textContent = slug ? template.dataset.base.replace(/\/+$/, '/') + slug + '/' : url;
    }
    inputs.slug.addEventListener('input', refresh);
    refresh();
    dialog.append(form);
    document.body.append(dialog);
    return new Promise(resolve => {
      let result = null;
      dialog.addEventListener('close', () => { dialog.remove(); resolve(result); }, { once: true });
      form.querySelector('[type="button"]').onclick = () => dialog.close();
      form.onsubmit = event => {
        event.preventDefault();
        const key = Array.from(crypto.getRandomValues(new Uint8Array(16)), b => b.toString(16).padStart(2,'0')).join('');
        const placement = { key: media.placement?.key || key, slug: canAlias ? imageSlug(inputs.slug.value) : '' };
        result = { ...media, url, placement, title: inputs.title.value, alt: inputs.alt.value, caption: inputs.caption.value };
        delete result.uploadDraft;
        dialog.close();
      };
      dialog.showModal();
    });
  }

  // Work on the selected image token only. Never round-trip a CodeMirror
  // document through the DOM, and never apply an obsolete selection.
  document.addEventListener('toggle', async event => {
    const section = event.target;
    if (!section.open || !section.matches('details[data-ct-inline]')) return;
    const form = section.closest('form');
    const list = section.querySelector('div');
    const template = form.querySelector('template[data-ct-placement]');
    const mount = form.querySelector('[data-editor-engines]');
    const editor = mount ? window.JyavaniEditor.get(mount) : await window.JyavaniEditor.ready();
    if (!editor) return;
    const content = editor.getContent();
    const revision = editor.getRevision();
    list.replaceChildren();
    const tokens = /<!--[\s\S]*?-->|<(script|style|textarea|title)\b[^>]*>[\s\S]*?<\/\1\s*>|<img\s+(?:[^'"<>]|"[^"]*"|'[^']*')*>/gi;
    for (const match of content.matchAll(tokens)) {
      if (!/^<img\s/i.test(match[0])) continue;
      const fragment = document.createElement('template');
      fragment.innerHTML = match[0];
      const img = fragment.content.querySelector('img[data-media-id]:not([data-media-removed])');
      if (!img || !img.getAttribute('src') || !Number(img.dataset.mediaId)) continue;
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'btn';
      button.textContent = `${list.childElementCount+1}. ${img.title || img.alt || img.getAttribute('src')}`;
      list.append(button);
      button.onclick = async () => {
        const selected = await review(template, {
          id: img.dataset.mediaId, url: img.getAttribute('src'), title: img.title, alt: img.alt,
          slug: img.dataset.mediaSlug, caption: img.dataset.caption, placement: { key: img.dataset.mediaUsage }
        }, true);
        if (!selected) return;
        section.open = false;
        if (!form.isConnected || revision !== editor.getRevision() || content !== editor.getContent()) {
          window.alert(list.dataset.conflict);
          return;
        }
        img.alt = selected.alt;
        img.title = selected.title;
        img.dataset.mediaUsage = selected.placement.key;
        if (selected.placement.slug) img.dataset.mediaSlug = selected.placement.slug;
        else delete img.dataset.mediaSlug;
        if (selected.caption) img.dataset.caption = selected.caption;
        else delete img.dataset.caption;
        const end = match.index + match[0].length;
        let suffix = content.slice(end);
        let replacement = img.outerHTML;
        const caption = document.createElement('figcaption');
        caption.textContent = selected.caption;
        if (/^\s*<figcaption>[^<]*<\/figcaption>/i.test(suffix)) {
          suffix = suffix.replace(/^\s*<figcaption>[^<]*<\/figcaption>/i, () => selected.caption ? caption.outerHTML : '');
        } else if (selected.caption && /^\s*<\/figure>/i.test(suffix)) replacement += caption.outerHTML;
        else if (selected.caption && !/^\s*<figcaption\b/i.test(suffix) && /<p>\s*$/i.test(content.slice(0,match.index)) && /^\s*<\/p>/i.test(suffix)) {
          editor.setContent(content.slice(0,match.index).replace(/<p>\s*$/i, '') + '<figure>' + replacement + caption.outerHTML + '</figure>' + suffix.replace(/^\s*<\/p>/i, ''), { ifRevision: revision, source: 'plugin.content-translation.media' });
          return;
        }
        editor.setContent(content.slice(0,match.index) + replacement + suffix, { ifRevision: revision, source: 'plugin.content-translation.media' });
      };
    }
    if (!list.childElementCount) list.textContent = list.dataset.empty;
  }, true);

  document.addEventListener('jyavani:media:prepare', event => {
    const form = event.target;
    const template = form.querySelector('template[data-ct-placement]');
    const request = event.detail;
    if (!template || !['admin.content.translation','admin.content.editor'].includes(request.context.surface)
        || !['post','page'].includes(request.context.consumer) || !['content','featured'].includes(request.context.field)) return;
    request.context.content_locale = form.elements.ct_usage_locale.value;
    request.context.selection_mode = 'review';
    request.review = media => review(template, media);
  });

  document.addEventListener('input', event => {
    const input = event.target;
    if (!input.matches?.('[data-ct-featured-field]')) return;
    const flag = input.form?.elements[input.name + '_enabled'];
    if (flag) flag.value = '1';
  });

  document.addEventListener('jyavani:media:featured', event => {
    const form = event.target;
    if (!form.querySelector('template[data-ct-placement]')) return;
    const media = event.detail;
    for (const field of fields) {
      const name = 'featured_' + field + '_override';
      const value = field === 'slug' ? media.placement?.slug : media[field];
      form.elements[name].value = value || '';
      form.elements[name].dispatchEvent(new Event('input', { bubbles: true }));
      form.elements[name + '_enabled'].value = media.placement && (field !== 'slug' || value) ? '1' : '0';
    }
  });
})();
