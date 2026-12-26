/* Panel enhancements. Loaded by resources/views/admin/layout.blade.php. Every feature also works without it.
   - [data-picker] (components/admin/picker): live search + removable chips for a list of checkboxes. */
window.admPickers = (root) => root.querySelectorAll('[data-picker]').forEach((box) => {
  const items = () => [...box.querySelectorAll('li[data-label]')]; // read each time: a category added from the popup appears here
  const chips = box.querySelector('[data-chips]');
  const search = box.querySelector('[data-search]');

  const drawChips = () => {
    chips.replaceChildren(...items().filter((li) => li.querySelector('input').checked).map((li) => {
      const chip = document.createElement('button');
      chip.type = 'button';
      chip.className = 'adm-chip';
      chip.textContent = li.dataset.label + ' ×'; // textContent: never HTML
      chip.addEventListener('click', () => { li.querySelector('input').checked = false; drawChips(); });
      return chip;
    }));
  };

  search.addEventListener('input', () => {
    const q = search.value.trim().toLowerCase();
    items().forEach((li) => { li.hidden = q !== '' && !li.dataset.label.toLowerCase().includes(q); });
  });
  box.addEventListener('change', drawChips);
  drawChips();
});
window.admPickers(document); // layout.js calls it again for the pickers inside swapped content

/* - [data-copy]: copies the given text (e.g. a module shortcode). navigator.clipboard needs https/localhost, so
     where it is missing or refuses, the old execCommand('copy') on a temporary textarea is tried. */
const copyText = async (text) => {
  try { await navigator.clipboard.writeText(text); return true; } catch { /* fall through to execCommand */ }
  const box = document.createElement('textarea');
  box.value = text;
  document.body.appendChild(box);
  box.select();
  try { return document.execCommand('copy'); } catch { return false; } finally { box.remove(); }
};
document.addEventListener('click', async (e) => {
  const button = e.target.closest('[data-copy]');
  if (!button) return;
  const ok = await copyText(button.dataset.copy);
  button.classList.add(ok ? 'is-done' : 'is-failed'); // the icon stays; CSS shows a tick or a cross next to it
  setTimeout(() => button.classList.remove('is-done', 'is-failed'), 1500);
});

/* - [data-dropzone] (admin/media/index): drop or pick files, upload them one request each with fetch, then reload. */
document.querySelectorAll('[data-dropzone]').forEach((zone) => {
  const status = zone.querySelector('[data-dropzone-status]');
  const input = zone.querySelector('input[type=file]');
  const token = document.querySelector('meta[name="csrf-token"]').content;

  const upload = async (files) => {
    const problems = [];
    for (const [i, file] of [...files].entries()) {
      status.textContent = `در حال بارگذاری ${i + 1} از ${files.length}: ${file.name}`;
      const body = new FormData();
      body.append('files[]', file);
      try {
        const res = await fetch(zone.action, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token }, body });
        const json = await res.json();
        (json.errors || []).forEach((e) => problems.push(`${e.file}: ${e.message}`));
      } catch { problems.push(`${file.name}: بارگذاری نشد`); }
    }
    if (problems.length) { status.textContent = problems.join(' | '); setTimeout(() => location.reload(), 4000); } else { location.reload(); }
  };

  ['dragenter', 'dragover'].forEach((t) => zone.addEventListener(t, (e) => { e.preventDefault(); zone.classList.add('is-over'); }));
  ['dragleave', 'drop'].forEach((t) => zone.addEventListener(t, () => zone.classList.remove('is-over')));
  zone.addEventListener('drop', (e) => { e.preventDefault(); if (e.dataTransfer.files.length) upload(e.dataTransfer.files); });
  zone.addEventListener('submit', (e) => { if (input.files.length) { e.preventDefault(); upload(input.files); } });
});

/* - [data-view-select] (module form): shows only the settings group of the chosen view ([data-view-fields="id"]). */
const viewSelect = document.querySelector('[data-view-select]');
if (viewSelect) {
  const showGroup = () => document.querySelectorAll('[data-view-fields]').forEach((group) => { group.hidden = group.dataset.viewFields !== viewSelect.value; });
  viewSelect.addEventListener('change', showGroup);
}

/* - [data-head-items] (components/admin/head-items): paste HTML tags -> rows; drag to reorder; remove. The pasted text is parsed
     with DOMParser into an inert document (nothing runs, nothing loads) and only copied into form fields as plain values. */
document.querySelectorAll('[data-head-items]').forEach((box) => {
  const allowed = box.dataset.tags.split(',');
  const list = box.querySelector('[data-head-list]');
  const template = box.querySelector('[data-row-template]');
  const paste = box.querySelector('[data-head-paste]');
  const note = box.querySelector('[data-head-note]');
  const importBtn = box.querySelector('[data-head-import]');
  const addBtn = box.querySelector('[data-row-add]');
  let counter = Date.now(); // unique field index; the ORDER is the DOM order
  let dragged = null;

  const wire = (row) => {
    row.querySelector('[data-row-remove]').addEventListener('click', () => row.remove());
    // the row is draggable only while the grip is held, so text in its fields stays selectable
    row.querySelector('[data-grip]').addEventListener('mousedown', () => { row.draggable = true; });
    row.addEventListener('dragstart', (e) => { if (e.target !== row) return; dragged = row; row.classList.add('is-dragging'); });
    row.addEventListener('dragend', () => { row.classList.remove('is-dragging'); row.draggable = false; dragged = null; });
  };
  list.querySelectorAll('[data-row]').forEach(wire);
  list.addEventListener('dragover', (e) => {
    if (!dragged) return;
    e.preventDefault();
    const after = [...list.querySelectorAll('[data-row]:not(.is-dragging)')].find((r) => e.clientY < r.getBoundingClientRect().top + r.offsetHeight / 2);
    after ? after.before(dragged) : list.append(dragged);
  });
  // Dragging starts from the grip only, so selecting text in the fields still works.
  list.addEventListener('mousedown', (e) => { const row = e.target.closest('[data-row]'); if (row) row.draggable = !!e.target.closest('.adm-ico'); });

  const addRow = (tag, attrs, text) => {
    const n = counter++;
    const row = template.content.firstElementChild.cloneNode(true);
    row.querySelectorAll('[name]').forEach((f) => { f.name = f.name.replace('__i__', n); });
    row.querySelector('select').value = tag;
    row.querySelector('input[type=text], input:not([type])').value = attrs;
    row.querySelector('textarea').value = text;
    wire(row); list.append(row);
  };
  const attrLine = (el) => [...el.attributes].map((a) => (a.value === '' ? a.name : a.name + '=' + (/^[^\s"]+$/.test(a.value) ? a.value : '"' + a.value + '"'))).join(' ');

  importBtn.hidden = false; addBtn.hidden = false;
  addBtn.addEventListener('click', () => addRow('', '', ''));
  importBtn.addEventListener('click', () => {
    const doc = new DOMParser().parseFromString('<!doctype html><html><head></head><body>' + paste.value + '</body></html>', 'text/html');
    const found = [...doc.head.children, ...doc.body.children];
    let added = 0; const skipped = [];
    found.forEach((el) => {
      const name = el.tagName.toLowerCase();
      if (name === 'script' && /ld\+json/i.test(el.getAttribute('type') || '')) { allowed.includes('jsonld') ? (addRow('jsonld', '', el.textContent.trim()), added++) : skipped.push('JSON-LD'); return; }
      if (!allowed.includes(name)) { skipped.push('<' + name + '>'); return; }
      if (name === 'title' || name === 'style' || (name === 'script' && !el.hasAttribute('src'))) { addRow(name, name === 'script' ? attrLine(el) : '', el.textContent.trim()); added++; return; }
      addRow(name, attrLine(el), ''); added++;
    });
    note.textContent = `${added} مورد افزوده شد.` + (skipped.length ? ` پشتیبانی/اجازه نشد: ${skipped.join('، ')}` : '');
    if (added) paste.value = '';
  });
});

/* - Shell: menu groups toggle; the slim menu is remembered; on a phone
     the menu opens as a drawer. Storage may be blocked, so every access is guarded. */
const shell = document.querySelector('[data-shell]');
if (shell) {
  const store = { get: (k) => { try { return localStorage.getItem(k); } catch { return null; } }, set: (k, v) => { try { localStorage.setItem(k, v); } catch { /* private mode */ } } };
  // the saved choice was already applied by shell-init.js (in <head>); here only the toggle
  shell.querySelector('[data-collapse]').addEventListener('click', () => store.set('adm-slim', document.documentElement.classList.toggle('is-slim') ? '1' : '0'));
  shell.querySelectorAll('[data-group-toggle]').forEach((b) => b.addEventListener('click', () => {
    const open = b.closest('[data-group]').classList.toggle('is-open');
    b.setAttribute('aria-expanded', open);
  }));
  const drawer = (open) => shell.classList.toggle('is-open', open);
  shell.querySelector('[data-menu-open]').addEventListener('click', () => drawer(true));
  shell.querySelector('[data-menu-close]').addEventListener('click', () => drawer(false));
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') drawer(false); });
}

/* - Every panel form is validated by the server (Persian messages, error summary, the tab with the error opens): the browser's own
     checks would stop on a field inside a hidden tab ("not focusable"). */
document.querySelectorAll('form').forEach((f) => { f.noValidate = true; });

/* - [data-tabs] (any form): every child with data-tab="Title" becomes a tab; the first one (or the first holding an
     error) opens. data-tab-icon adds a Lucide icon. Without scripts all panels stay visible. */
document.querySelectorAll('[data-tabs]').forEach((box) => {
  const panels = [...box.querySelectorAll('[data-tab]')].filter((p) => p.closest('[data-tabs]') === box); // the form may sit between the box and its panels
  if (panels.length < 2) { box.classList.add('is-ready'); return; } // nothing to build: just show it
  const list = document.createElement('div');
  list.className = 'adm-tablist';
  list.setAttribute('role', 'tablist');
  const tabs = panels.map((panel, i) => {
    const tab = document.createElement('button');
    tab.type = 'button'; tab.className = 'adm-tab'; tab.setAttribute('role', 'tab');
    if (panel.dataset.tabIcon) {
      const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
      svg.setAttribute('class', 'adm-ico');
      const use = document.createElementNS('http://www.w3.org/2000/svg', 'use');
      use.setAttribute('href', '/admin/vendor/lucide/sprite.svg#' + panel.dataset.tabIcon);
      svg.append(use); tab.append(svg);
    }
    tab.append(panel.dataset.tab); // text node: never HTML
    tab.classList.toggle('has-error', !!panel.querySelector('.adm-error:not(:empty)'));
    tab.addEventListener('click', () => show(i));
    return tab;
  });
  const show = (n) => {
    panels.forEach((p, i) => { p.hidden = i !== n; tabs[i].setAttribute('aria-selected', i === n); });
    try { history.replaceState(null, '', '#' + encodeURIComponent(panels[n].dataset.tab)); } catch { /* ignore */ }
  };
  list.append(...tabs);
  box.prepend(list);
  const wanted = panels.findIndex((p) => '#' + encodeURIComponent(p.dataset.tab) === location.hash);
  const failing = panels.findIndex((p) => p.querySelector('.adm-error:not(:empty)'));
  show(failing >= 0 ? failing : Math.max(wanted, 0));
  box.classList.add('is-ready');
  if (failing >= 0) panels[failing].querySelector('.adm-error:not(:empty)').closest('.adm-field, .adm-check')?.querySelector('input, select, textarea')?.focus();
});

/* - [data-reveal="inputId"] button: shows/hides a password while pressed on. */
document.querySelectorAll('[data-reveal]').forEach((b) => b.addEventListener('click', () => {
  const input = document.getElementById(b.dataset.reveal);
  const show = input.type === 'password';
  input.type = show ? 'text' : 'password';
  b.setAttribute('aria-pressed', show);
  b.querySelectorAll('use').forEach((u) => u.setAttribute('href', '/admin/vendor/lucide/sprite.svg#' + (show ? 'eye-off' : 'eye')));
}));

/* - [data-confirm="question"] on a submit button: asks in the shared dialog first, then submits that button's form. */
const confirmBox = document.getElementById('adm-confirm');
const ask = (text, then, otherwise) => {
  confirmBox.querySelector('[data-confirm-text]').textContent = text;
  confirmBox.addEventListener('close', () => { confirmBox.returnValue === 'ok' ? then() : otherwise?.(); }, { once: true });
  confirmBox.returnValue = '';
  confirmBox.showModal();
};
if (confirmBox && confirmBox.showModal) {
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-confirm]');
    if (!b || b.dataset.confirmed) return;
    e.preventDefault();
    ask(b.dataset.confirm, () => { b.dataset.confirmed = '1'; b.click(); });
  });
}

/* - [data-danger="warning"] [data-danger-confirm="field"] on a checkbox or textarea: turning it on / adding something asks with that warning first;
     "ok" sets the form's hidden `field` to 1 (the server refuses the change without it), anything else puts the old value back. */
document.querySelectorAll('[data-danger]').forEach((el) => {
  const flag = el.form.querySelector(`[name="${el.dataset.dangerConfirm}"]`);
  const words = (t) => t.toLowerCase().split(/[\s,]+/).filter(Boolean);
  const risky = () => (el.type === 'checkbox' ? el.checked : words(el.value).some((w) => !words(el.defaultValue).includes(w))); // only a NEW word is risky
  el.addEventListener('change', () => {
    if (!risky()) { flag.value = '0'; return; }
    ask(el.dataset.danger, () => { flag.value = '1'; }, () => { el.type === 'checkbox' ? el.checked = el.defaultChecked : el.value = el.defaultValue; flag.value = '0'; });
  });
});

/* - [data-ctx] rows (page tree, categories): right-click (or the "⋯" button) opens a menu built from the row's JSON
     data-ctx: [{label, icon, href?, target?, dialog?, danger?}]. An item with `dialog` opens <dialog id=...> and passes
     the row's data to it through the [data-ctx-fill] elements. */
const ctx = document.createElement('ul');
ctx.className = 'adm-ctx'; ctx.hidden = true; ctx.setAttribute('role', 'menu');
document.body.append(ctx);
let ctxRow = null;
const closeCtx = () => { ctx.hidden = true; ctxRow?.classList.remove('is-ctx'); ctxRow = null; };
const icon = (name) => {
  const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  svg.setAttribute('class', 'adm-ico');
  const use = document.createElementNS('http://www.w3.org/2000/svg', 'use');
  use.setAttribute('href', '/admin/vendor/lucide/sprite.svg#' + name);
  svg.append(use);
  return svg;
};
const openCtx = (row, x, y) => {
  closeCtx();
  ctxRow = row; row.classList.add('is-ctx');
  const data = JSON.parse(row.dataset.ctx);
  ctx.replaceChildren(...data.map((item) => {
    const li = document.createElement('li');
    const el = document.createElement(item.href ? 'a' : 'button');
    if (item.href) { el.href = item.href; if (item.target) { el.target = item.target; el.rel = 'noopener'; } } else { el.type = 'button'; }
    el.setAttribute('role', 'menuitem');
    if (item.danger) el.classList.add('is-danger');
    el.append(icon(item.icon), item.label);
    if (item.dialog) el.addEventListener('click', () => openDialog(item.dialog, row, item));
    if (item.post) el.addEventListener('click', () => { closeCtx(); sendDelete(item.post, 'POST'); }); // one click, no dialog (e.g. duplicate)
    if (item.delete) el.addEventListener('click', () => { closeCtx(); ask(item.text, () => sendDelete(item.delete)); });
    li.append(el);
    return li;
  }));
  ctx.hidden = false;
  ctx.style.insetInlineStart = ''; // positioned in physical px below (fixed element)
  ctx.style.left = Math.max(0, Math.min(x, innerWidth - ctx.offsetWidth - 8)) + 'px';
  ctx.style.top = Math.max(0, Math.min(y, innerHeight - ctx.offsetHeight - 8)) + 'px';
  ctx.querySelector('a, button')?.focus();
};
/* A DELETE request as a real form post (with the CSRF token), so the server answers with its normal redirect. */
const sendDelete = (action, method = 'DELETE') => {
  const form = document.createElement('form');
  form.method = 'post'; form.action = action;
  [['_token', document.querySelector('meta[name="csrf-token"]').content], ...(method === 'POST' ? [] : [['_method', method]])].forEach(([name, value]) => form.append(Object.assign(document.createElement('input'), { type: 'hidden', name, value })));
  document.body.append(form);
  form.submit();
};
const openDialog = (id, row, item) => {
  const dialog = document.getElementById(id);
  dialog.querySelectorAll('[data-ctx-fill]').forEach((el) => {
    const v = item[el.dataset.ctxFill] ?? '';
    el.matches('form') ? (el.action = v) : (el.textContent = v);
  });
  dialog.querySelectorAll('[data-hide-id]').forEach((el) => { el.hidden = String(el.dataset.hideId) === String(item.id); });
  dialog.querySelector('form')?.reset(); // a choice made last time is not kept (the modules question must be answered again)
  dialog.querySelector('[data-pick-first]')?.click();
  dialog.showModal();
};
/* [data-page-copy="url"] (page edit toolbar): opens the same "copy to…" dialog as the page tree's menu. */
document.addEventListener('click', (e) => {
  const b = e.target.closest('[data-page-copy]');
  b && openDialog('adm-copy', null, { action: b.dataset.pageCopy, id: null });
});
document.querySelectorAll('[data-ctx]').forEach((row) => {
  row.addEventListener('contextmenu', (e) => { e.preventDefault(); openCtx(row, e.clientX, e.clientY); });
  row.querySelector('[data-ctx-open]')?.addEventListener('click', (e) => { const r = e.currentTarget.getBoundingClientRect(); openCtx(row, r.left, r.bottom); });
});
document.addEventListener('click', (e) => { if (!ctx.contains(e.target) && !e.target.closest('[data-ctx-open]')) closeCtx(); });
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeCtx(); });
addEventListener('scroll', closeCtx, true);

/* - [data-tree-toggle] (tree rows): folds/unfolds the children of one item. */
document.querySelectorAll('[data-tree-toggle]').forEach((b) => b.addEventListener('click', () => b.closest('.adm-tree-item, .adm-ptree-item').classList.toggle('is-closed')));

/* - [data-dialog-close]: closes the dialog around the button without submitting. */
document.addEventListener('click', (e) => e.target.closest('[data-dialog-close]')?.closest('dialog').close());

/* - [data-attachments] (components/admin/attachments): sortable attached files with previews and a library to add from.
     The order of the <li> is the order submitted (attachments[]); a picked image can be the featured one (featured_id). */
document.querySelectorAll('[data-attachments]').forEach((box) => {
  const list = box.querySelector('[data-attach-list]');
  const empty = box.querySelector('[data-attach-empty]');
  const library = box.querySelector('[data-attach-library]');
  const grid = box.querySelector('[data-attach-grid]');
  const search = box.querySelector('[data-attach-search]');
  const confirm = box.querySelector('[data-attach-confirm]');
  const note = box.querySelector('[data-attach-note]');
  let kind = '';
  const picked = new Map();
  const sync = () => { empty.hidden = list.children.length > 0; };
  let dragged = null;

  const wire = (li) => {
    li.querySelector('[data-attach-up]').addEventListener('click', () => li.previousElementSibling?.before(li));
    li.querySelector('[data-attach-down]').addEventListener('click', () => li.nextElementSibling?.after(li));
    li.querySelector('[data-attach-remove]').addEventListener('click', () => { li.remove(); sync(); });
    li.addEventListener('dragstart', (e) => { dragged = li; li.classList.add('is-dragging'); e.dataTransfer.setData('text/plain', 'placement'); });
    li.addEventListener('dragend', () => { li.classList.remove('is-dragging'); dragged = null; });
  };
  list.querySelectorAll('.adm-attach-item').forEach(wire);
  list.addEventListener('dragover', (e) => {
    e.preventDefault();
    if (!dragged) return;
    const after = [...list.querySelectorAll('.adm-attach-item:not(.is-dragging)')].find((li) => e.clientY < li.getBoundingClientRect().top + li.offsetHeight / 2);
    after ? after.before(dragged) : list.append(dragged);
  });

  /* A new item is built with the DOM (textContent / attributes), never from HTML strings. */
  const add = (item) => {
    if (list.querySelector(`[data-id="${item.id}"]`)) return;
    const li = document.createElement('li');
    li.className = 'adm-attach-item'; li.draggable = true; li.dataset.id = item.id; li.dataset.kind = item.kind;
    const mk = (tag, cls, attrs = {}) => Object.assign(document.createElement(tag), { className: cls ?? '' }, attrs);
    li.append(icon('grip-vertical'));
    if (item.thumb) { li.append(mk('img', '', { src: item.thumb, alt: '', width: 64, height: 64 })); } else { li.append(mk('span', 'adm-tile-type', { textContent: item.kind })); }
    li.append(mk('span', 'adm-attach-name', { textContent: item.name }), mk('input', '', { type: 'hidden', name: 'attachments[]', value: item.id }));
    const vis = mk('label', 'adm-check', { title: 'خاموش = روی رکورد می‌ماند ولی به نما داده نمی‌شود' });
    vis.append(Object.assign(mk('input', '', { type: 'checkbox', name: 'visible[]', value: item.id }), { checked: true }), ' نمایش');
    li.append(vis);
    if (item.kind === 'image') {
      const label = mk('label', 'adm-check');
      label.append(mk('input', '', { type: 'radio', name: 'featured_id', value: item.id }), ' شاخص');
      li.append(label);
    }
    [['up', 'chevron-up', 'بالا'], ['down', 'chevron-down', 'پایین'], ['remove', 'x', 'حذف از پیوست‌ها']].forEach(([k, ic, label]) => {
      const b = mk('button', 'adm-iconbtn' + (k === 'remove' ? ' is-danger' : ''), { type: 'button' });
      b.setAttribute(`data-attach-${k}`, ''); b.setAttribute('aria-label', label); b.append(icon(ic)); li.append(b);
    });
    wire(li); list.append(li); sync();
  };

  const load = async () => {
    const res = await fetch(`${box.dataset.pickerUrl}?kind=${encodeURIComponent(kind)}&q=${encodeURIComponent(search.value.trim())}`, { headers: { Accept: 'application/json' } });
    const items = res.ok ? await res.json() : [];
    grid.replaceChildren(...items.map((item) => {
      const attached = !!list.querySelector(`[data-id="${item.id}"]`);
      const b = document.createElement('button');
      b.type = 'button'; b.className = 'adm-media-pick-item'; b.disabled = attached; // already attached: shown, not selectable
      b.setAttribute('aria-pressed', picked.has(item.id) ? 'true' : 'false');
      if (item.thumb) { const img = document.createElement('img'); img.src = item.thumb; img.alt = ''; b.append(img); } else { b.append(Object.assign(document.createElement('span'), { textContent: item.kind })); }
      b.append(Object.assign(document.createElement('span'), { textContent: item.name }));
      b.addEventListener('click', () => {
        picked.has(item.id) ? picked.delete(item.id) : picked.set(item.id, item);
        b.setAttribute('aria-pressed', picked.has(item.id) ? 'true' : 'false');
        confirm.disabled = picked.size === 0;
        confirm.lastChild.textContent = picked.size ? `افزودن ${picked.size} مورد` : 'افزودن انتخاب‌شده‌ها';
      });
      return b;
    }));
    if (!items.length) grid.textContent = 'موردی پیدا نشد.';
  };
  let timer;
  search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(load, 250); });
  box.querySelectorAll('[data-attach-kinds] [data-kind]').forEach((tab) => tab.addEventListener('click', () => {
    kind = tab.dataset.kind;
    box.querySelectorAll('[data-attach-kinds] [data-kind]').forEach((t) => t.setAttribute('aria-selected', String(t === tab)));
    load();
  }));
  confirm.addEventListener('click', () => { picked.forEach(add); picked.clear(); confirm.disabled = true; library.close(); });
  box.querySelector('[data-attach-open]').addEventListener('click', () => { picked.clear(); confirm.disabled = true; library.showModal(); load(); });

  /* Upload right here: each file is sent to the media library and attached at once. */
  box.querySelector('[data-attach-upload]').addEventListener('change', async (e) => {
    const token = document.querySelector('meta[name="csrf-token"]').content;
    for (const file of e.target.files) {
      note.textContent = `در حال بارگذاری ${file.name}…`;
      const body = new FormData(); body.append('files[]', file);
      const res = await fetch(box.dataset.uploadUrl, { method: 'POST', body, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token } }).catch(() => null);
      const out = res?.ok ? await res.json() : null;
      out?.uploaded.forEach(add);
      note.textContent = out?.errors?.[0] ? `${file.name}: ${out.errors[0].message}` : (out ? '' : `${file.name}: بارگذاری انجام نشد.`);
    }
    e.target.value = '';
  });
  box.querySelector('[data-attach-tools]').hidden = false; // without JS neither button works, so the bar stays hidden
});

/* Busy overlay: window.admBusy(true|false) counts the running jobs; a form that submits normally shows it too (after a short delay, so quick answers do not flash). */
{
  const loader = document.querySelector('[data-loader]');
  let jobs = 0; let timer;
  window.admBusy = (on) => {
    jobs = Math.max(0, jobs + (on ? 1 : -1));
    clearTimeout(timer);
    if (!loader) return;
    if (jobs > 0) timer = setTimeout(() => { loader.hidden = false; }, 150); else loader.hidden = true;
  };
  document.addEventListener('submit', (e) => {
    if (e.defaultPrevented || e.target.method === 'dialog' || e.target.target === '_blank' || e.target.method === 'get') return;
    window.admBusy(true);
  });
  window.addEventListener('pageshow', () => { jobs = 0; if (loader) loader.hidden = true; }); // back button (page restored from memory)
}

/* Done-message toast: closes with its button or after 10 s; hovering keeps it. */
window.admToast = (root = document) => root.querySelectorAll('[data-toast]').forEach((t) => {
  let timer = setTimeout(() => t.remove(), 10000);
  t.addEventListener('mouseenter', () => clearTimeout(timer));
  t.addEventListener('mouseleave', () => { timer = setTimeout(() => t.remove(), 4000); });
  t.querySelector('[data-toast-close]')?.addEventListener('click', () => t.remove());
});
window.admToast();

/* Required fields: a red star after the label text (the control carries `required`). */
window.admRequired = (root) => root.querySelectorAll('label.adm-field').forEach((l) => {
  l.querySelector(':scope > :is(input, select, textarea)')?.toggleAttribute('aria-invalid', !!l.querySelector(':scope > .adm-error')?.textContent.trim());
  const text = [...l.childNodes].find((n) => n.nodeType === 3 && n.textContent.trim());
  if (!text || l.querySelector('.adm-req') || !l.querySelector(':scope > :is(input, select, textarea)[required]')) return;
  const wrap = document.createElement('span'); // one grid item: the text and its star stay on the same line
  const star = document.createElement('b');
  star.className = 'adm-req'; star.textContent = '*'; star.setAttribute('aria-hidden', 'true');
  text.replaceWith(wrap); wrap.append(text, star);
});
window.admRequired(document);

/* Theme: light/dark, remembered in this browser (shell-init.js applies it before the first paint). */
document.querySelector('[data-theme-toggle]')?.addEventListener('click', () => {
  const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
  document.documentElement.dataset.theme = next;
  try { localStorage.setItem('adm-theme', next); } catch { /* private mode */ }
});

/* Popups that hold another panel screen ([data-embed]): quick create / edit of a view or a category without leaving this form.
   The screen opens with ?embed=1 (menu hidden). After it saves, the new or changed item is put into the field that opened it. */
{
  const dialog = document.getElementById('adm-embed');
  const frame = dialog?.querySelector('iframe');
  let opener = null; let loads = 0;
  const done = (kind, id, title) => {
    if (kind === 'view') {
      const select = document.querySelector(opener.dataset.embedSelect);
      let option = [...select.options].find((o) => o.value === id);
      if (!option) { option = new Option('', id); select.add(option); }
      option.textContent = title; select.value = id;
      select.dispatchEvent(new Event('change', { bubbles: true }));
    } else {
      const list = opener.closest('[data-picker]').querySelector('.adm-picker-list');
      let li = list.querySelector(`input[value="${id}"]`)?.closest('li');
      if (!li) {
        li = document.createElement('li');
        const input = document.createElement('input');
        input.type = 'checkbox'; input.name = list.querySelector('input[type=checkbox]')?.name || 'categories[]'; input.value = id;
        const label = document.createElement('label');
        label.append(input, ' ');
        li.append(label); list.prepend(li);
      }
      li.dataset.label = title; li.querySelector('label').lastChild.textContent = title;
      li.querySelector('input').checked = true;
      list.dispatchEvent(new Event('change', { bubbles: true }));
    }
  };
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-embed]');
    if (!b || !dialog) return;
    const id = b.dataset.embedSelect ? document.querySelector(b.dataset.embedSelect).value : '';
    if (b.dataset.embedUrl.includes('{id}') && !id) { alert('اول یک مورد را انتخاب کنید.'); return; }
    opener = b; loads = 0;
    dialog.querySelector('[data-embed-title]').textContent = b.title || '';
    frame.src = b.dataset.embedUrl.replace('{id}', id);
    dialog.showModal();
  });
  frame?.addEventListener('load', () => {
    loads += 1;
    const doc = frame.contentDocument;
    const id = doc?.location.pathname.match(/\/(\d+)\/edit$/)?.[1];
    if (loads > 1 && id && doc.querySelector('[data-toast]') && !doc.querySelector('.adm-alert')) done(opener.dataset.embed, id, doc.querySelector('input[name=title]').value);
  });
  dialog?.querySelector('[data-embed-close]').addEventListener('click', () => { dialog.close(); frame.src = 'about:blank'; });
  if (document.body.classList.contains('adm-embed')) { // inside the popup: every POST keeps the flag, so the redirect stays embedded
    document.addEventListener('submit', (e) => {
      if (e.target.method !== 'post') return;
      const u = new URL(e.target.action); u.searchParams.set('embed', '1'); e.target.action = u;
    }, true);
  }
}

/* Menu page tree filter: text + status, in the browser. A page stays visible when it or any page under it matches. */
document.querySelectorAll('[data-page-filter]').forEach((box) => {
  const q = box.querySelector('[data-pf-q]'); const st = box.querySelector('[data-pf-status]');
  const items = [...box.closest('.adm-group').querySelectorAll('.adm-ptree-item')];
  const run = () => {
    const text = q.value.trim().toLowerCase(); const status = st.value;
    const own = (li) => (!text || li.dataset.title.includes(text)) && (!status || li.dataset.status === status);
    items.forEach((li) => { li.hidden = !(own(li) || [...li.querySelectorAll('.adm-ptree-item')].some(own)); });
    if (text || status) items.forEach((li) => li.classList.remove('is-closed'));
  };
  q.addEventListener('input', run); st.addEventListener('change', run);
});

/* A select with [data-switch] shows the [data-when="value"] blocks of its form for the chosen value, hides the [data-hide-when="value"] ones and makes [data-readonly-when="value"] fields read-only. */
const applySwitch = (sel) => {
  const scope = sel.closest('[data-switch-scope]') ?? sel.form; // a block can have its own select (the own-view fieldset)
  scope.querySelectorAll('[data-when]').forEach((el) => { el.hidden = el.dataset.when !== sel.value; });
  scope.querySelectorAll('[data-hide-when]').forEach((el) => { el.hidden = el.dataset.hideWhen === sel.value; });
  scope.querySelectorAll('[data-readonly-when]').forEach((el) => { el.readOnly = el.dataset.readonlyWhen === sel.value; });
};
/* The own-view block is sent only while it is open: a closed <details> keeps its fieldset disabled. */
document.addEventListener('toggle', (e) => { if (e.target.matches?.('[data-own-view]')) e.target.querySelector('fieldset').disabled = !e.target.open; }, true);
/* Delegated, so a select that arrives with a swapped page (layout screen) works without a reload. */
document.addEventListener('change', (e) => e.target.matches?.('[data-switch]') && applySwitch(e.target));
window.admSwitches = (root = document) => root.querySelectorAll('[data-switch]').forEach(applySwitch);
window.admSwitches();

/* Help popups: [data-dialog-open="id"] opens that <dialog>; [data-dialog-close] inside it closes it. */
document.addEventListener('click', (e) => {
  const open = e.target.closest('[data-dialog-open]');
  if (open) { e.preventDefault(); document.getElementById(open.dataset.dialogOpen)?.showModal(); }
  else if (e.target.closest('[data-dialog-close]')) e.target.closest('dialog').close();
});

/* [data-copy="text"] copies the text to the clipboard and shows a check mark for a moment. */
document.addEventListener('click', async (e) => {
  const btn = e.target.closest('[data-copy]');
  if (!btn) return;
  try { await navigator.clipboard.writeText(btn.dataset.copy); } catch { return; } // needs https (or localhost); the readonly field next to it can be copied by hand
  const was = btn.title; btn.title = 'کپی شد'; btn.classList.add('is-copied');
  setTimeout(() => { btn.title = was; btn.classList.remove('is-copied'); }, 1500);
});

/* Folder name of a full-HTML template: checks it while typing (valid / taken by another template / folder already exists)
   and shows the "share the folder" tick and the merge-or-replace choice only when they matter. The server repeats every check. */
document.querySelectorAll('[data-theme-name]').forEach((input) => {
  const form = input.form;
  const [msg, share, mode, file] = ['[data-theme-msg]', '[data-theme-share]', '[data-theme-zipmode]', '[data-theme-zip]'].map((s) => form.querySelector(s));
  let timer; let state = {};
  const paint = () => { share.hidden = !state.taken_by; mode.hidden = !(state.folder && file.files.length); };
  const check = async () => {
    const name = input.value.trim();
    state = {};
    input.removeAttribute('aria-invalid');
    if (name) {
      try {
        state = await (await fetch(`${input.dataset.url}?name=${encodeURIComponent(name)}&except=${input.dataset.except}`, { headers: { Accept: 'application/json' } })).json();
      } catch { return; }
    }
    msg.textContent = !name ? '' : !state.valid ? 'نام نامعتبر است: فقط حروف کوچک انگلیسی، عدد، خط تیره و آندرلاین (بدون دو خط تیره پشت‌سر هم).'
      : state.taken_by ? `این نام برای قالب «${state.taken_by}» انتخاب شده است؛ یا نام دیگری بگذارید یا تیک اشتراک را بزنید.`
      : state.folder ? 'این نام آزاد است و پوشه‌ای با این نام از قبل در سرور هست.' : 'این نام آزاد است.';
    name && !state.valid && input.setAttribute('aria-invalid', '');
    paint();
  };
  input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(check, 300); });
  file.addEventListener('change', paint);
  check();
  uploadWithProgress(form, file);
});

/* The zip goes up with XMLHttpRequest (fetch cannot report upload progress). Cancelling aborts the request: PHP only starts the save after the whole
   body has arrived, so an aborted upload never touches the template or the folder. Once the bytes are all sent the cancel button hides (the server is saving). */
function uploadWithProgress(form, file) {
  const box = form.querySelector('[data-upload]');
  const [bar, text, cancel] = ['progress', '[data-upload-text]', '[data-upload-cancel]'].map((s) => box.querySelector(s));
  const buttons = form.querySelectorAll('button[type=submit]');
  let xhr;
  const reset = (message, failed) => { buttons.forEach((b) => { b.disabled = false; }); cancel.hidden = true; text.textContent = message; box.classList.toggle('is-failed', failed); bar.hidden = true; };
  form.addEventListener('submit', (e) => {
    if (e.defaultPrevented || !file.files.length) return;
    e.preventDefault();
    xhr = new XMLHttpRequest();
    xhr.open('POST', form.action);
    xhr.setRequestHeader('Accept', 'application/json');
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    buttons.forEach((b) => { b.disabled = true; });
    box.hidden = false; box.classList.remove('is-failed'); bar.hidden = false; bar.value = 0; cancel.hidden = false;
    xhr.upload.onprogress = (p) => { if (p.lengthComputable) { bar.value = Math.round((p.loaded / p.total) * 100); text.textContent = `در حال بارگذاری… ${bar.value}٪`; } };
    xhr.upload.onload = () => { bar.value = 100; cancel.hidden = true; text.textContent = 'بارگذاری کامل شد؛ در حال بررسی و استخراج فایل‌ها…'; };
    xhr.onload = () => {
      let body = {};
      try { body = JSON.parse(xhr.responseText); } catch { /* not JSON: the server refused before our code ran */ }
      if (xhr.status >= 200 && xhr.status < 300 && body.redirect) { window.location.assign(body.redirect); return; }
      const errors = body.errors ? Object.values(body.errors).flat().join(' ') : '';
      reset(errors || (xhr.status === 413 ? 'حجم درخواست از post_max_size این سرور بیشتر است؛ زیپ را کوچک‌تر کنید.' : body.message || 'ذخیره نشد؛ دوباره تلاش کنید.'), true);
    };
    xhr.onerror = () => reset('اتصال قطع شد؛ چیزی ذخیره نشد. دوباره تلاش کنید.', true);
    xhr.onabort = () => reset('بارگذاری لغو شد؛ هیچ تغییری ذخیره نشد.', false);
    xhr.send(new FormData(form, e.submitter));
  });
  cancel.addEventListener('click', () => xhr?.abort());
}
