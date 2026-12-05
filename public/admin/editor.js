/* Rich-text editor for textarea[data-richtext] (record and page content).

   Uses Jodit (MIT), vendored in /admin/vendor/jodit/ (see docs/deployment-checklist.md). Without those files, or without
   JavaScript, the textarea stays a plain HTML field, so nothing breaks. Whatever this editor produces, the SERVER sanitises
   it again (App\Support\HtmlSanitizer): this file is convenience, never security.

   What it adds to Jodit:
   - "insert from media library" (images, video, audio, and any other file as a download link) via GET /admin/media/picker;
   - image/video resizing, written back as width/height attributes (the sanitiser drops style attributes);
   - the HTML source mode with a plain textarea (the default Ace editor would load from a CDN, which the CSP blocks). */
(() => {
  if (!window.Jodit) return;

  const el = (tag, attrs = {}, text = '') => {
    const node = document.createElement(tag);
    Object.entries(attrs).forEach(([k, v]) => node.setAttribute(k, v));
    node.textContent = text;
    return node;
  };

  /* The HTML to insert for one library item: element built by the DOM so every value is escaped. */
  const htmlFor = (item) => {
    let node;
    if (item.kind === 'image') node = el('img', { src: item.url, alt: item.alt || item.name, width: '480' });
    else if (item.kind === 'video') node = el('video', { src: item.url, controls: 'controls', width: '480' });
    else if (item.kind === 'audio') node = el('audio', { src: item.url, controls: 'controls' });
    else node = el('a', { href: item.url, download: item.name }, `${item.name}${item.format ? ` (${item.format})` : ''}`);
    return node.outerHTML;
  };

  const openLibrary = (editor) => {
    const dialog = editor.dlg({ closeOnClickOverlay: true });
    const search = el('input', { type: 'search', placeholder: 'جست‌وجو', 'aria-label': 'جست‌وجو' });
    const kind = el('select', { 'aria-label': 'نوع' });
    [['', 'همه'], ['image', 'تصویر'], ['video', 'ویدیو'], ['audio', 'صوت'], ['file', 'سند']].forEach(([v, t]) => kind.append(el('option', { value: v }, t)));
    const grid = el('div', { class: 'adm-media-pick-grid' });
    const box = el('div', { class: 'adm-media-pick' });
    box.append(Object.assign(el('div', { class: 'adm-media-pick-bar' }), {}), grid);
    box.firstChild.append(search, kind);

    const load = async () => {
      const res = await fetch(`/admin/media/picker?kind=${encodeURIComponent(kind.value)}&q=${encodeURIComponent(search.value)}`, { headers: { Accept: 'application/json' } });
      const items = res.ok ? await res.json() : [];
      grid.replaceChildren(...items.map((item) => {
        const button = el('button', { type: 'button', class: 'adm-media-pick-item' });
        button.append(item.thumb ? el('img', { src: item.thumb, alt: '' }) : el('span', {}, item.kind), el('span', {}, item.name));
        button.addEventListener('click', () => { editor.s.insertHTML(htmlFor(item)); dialog.close(); });
        return button;
      }));
      if (!items.length) grid.textContent = 'موردی پیدا نشد.';
    };
    let timer;
    search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(load, 250); });
    kind.addEventListener('change', load);

    dialog.setHeader('کتابخانهٔ رسانه');
    dialog.setContent(box);
    dialog.open();
    load();
  };

  Jodit.defaultOptions.controls.insertMedia = { icon: 'image', tooltip: 'درج از کتابخانهٔ رسانه', exec: openLibrary };

  /* Jodit sizes with inline style (and wraps some media in <jodit-media>); the site keeps only width/height attributes. */
  const normalise = (html) => {
    const doc = new DOMParser().parseFromString(html, 'text/html');
    doc.querySelectorAll('jodit-media').forEach((wrap) => wrap.replaceWith(...wrap.childNodes));
    doc.querySelectorAll('img, video').forEach((node) => {
      ['width', 'height'].forEach((dim) => {
        const v = node.style[dim];
        if (v) node.setAttribute(dim, v.replace(/px$/, ''));
      });
      node.removeAttribute('style');
    });
    return doc.body.innerHTML;
  };

  /* Same list as config('cms.editor_colors') and public/content.css: the sanitiser keeps only these colours. */
  const COLORS = ['1f2937', 'dc2626', 'ea580c', 'ca8a04', '16a34a', '0891b2', '2563eb', '7c3aed', 'db2777', '6b7280', 'ffffff'].map((c) => '#' + c);

  /* Text direction of the current block (written as dir="rtl|ltr", which the sanitiser keeps). */
  Jodit.defaultOptions.controls.direction = {
    text: 'RTL/LTR', tooltip: 'جهت متن (چپ‌به‌راست / راست‌به‌چپ)',
    exec: (editor) => {
      const block = Jodit.modules.Dom.closest(editor.s.current(), ['p', 'h2', 'h3', 'h4', 'li', 'blockquote'], editor.editor);
      if (block) block.setAttribute('dir', block.getAttribute('dir') === 'ltr' ? 'rtl' : 'ltr');
      editor.synchronizeValues();
    },
  };

  const start = (area) => {
    const editor = Jodit.make(area, {
      language: 'fa',
      direction: 'rtl',
      height: 480,
      enter: 'P',
      sourceEditor: 'area',
      askBeforePasteHTML: false,
      defaultActionOnPaste: 'insert_clear_html',
      toolbarAdaptive: false, // every button visible (wrapping onto more rows) so "insert from media" is never hidden behind a "more" menu
      colors: COLORS,
      controls: { fontsize: { list: [12, 14, 18, 24, 32] }, font: { list: { 'sans-serif': 'Sans', serif: 'Serif', monospace: 'Mono' } } },
      buttons: ['source', '|', 'bold', 'italic', 'underline', 'strikethrough', '|', 'font', 'fontsize', 'brush', 'paragraph', '|', 'ul', 'ol', 'quote', 'hr', '|',
        'align', 'direction', 'indent', 'outdent', '|', 'link', 'insertMedia', 'table', '|', 'subscript', 'superscript', '|',
        'cut', 'copy', 'paste', 'selectall', 'copyformat', 'find', '|', 'undo', 'redo', 'eraser', 'fullsize'],
      resizer: { showSize: true, hideSizeTimeout: 1500, forImageChangeAttributes: true, min_width: 32, min_height: 32 },
      link: { openInNewTabCheckbox: true, noFollowCheckbox: false },
    });
    area.form.addEventListener('submit', () => { area.value = normalise(editor.value); });
  };

  /* An editor made inside a hidden tab measures 0 px wide (its toolbar collapses), so it starts when its tab is first shown. */
  document.querySelectorAll('textarea[data-richtext]').forEach((area) => {
    const panel = area.closest('[data-tab]');
    if (!panel || !panel.hidden) return start(area);
    new MutationObserver((_, watcher) => { if (!panel.hidden) { watcher.disconnect(); start(area); } }).observe(panel, { attributes: true, attributeFilter: ['hidden'] });
  });
})();
