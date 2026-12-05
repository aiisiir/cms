/* Panel enhancements. Loaded by resources/views/admin/layout.blade.php. Every feature also works without it.
   - [data-picker] (components/admin/picker): live search + removable chips for a list of checkboxes. */
document.querySelectorAll('[data-picker]').forEach((box) => {
  const items = [...box.querySelectorAll('li[data-label]')];
  const chips = box.querySelector('[data-chips]');
  const search = box.querySelector('[data-search]');

  const drawChips = () => {
    chips.replaceChildren(...items.filter((li) => li.querySelector('input').checked).map((li) => {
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
    items.forEach((li) => { li.hidden = q !== '' && !li.dataset.label.toLowerCase().includes(q); });
  });
  box.addEventListener('change', drawChips);
  drawChips();
});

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
document.querySelectorAll('[data-copy]').forEach((button) => {
  button.addEventListener('click', async () => {
    const label = button.textContent;
    button.textContent = (await copyText(button.dataset.copy)) ? 'کپی شد ✓' : 'کپی نشد';
    setTimeout(() => { button.textContent = label; }, 1500);
  });
});

/* - [data-sortable] lists inside [data-sortable-url]: drag a module within or between parts, then save the whole
     arrangement with one PUT. Keyboard users get the same through the up/down buttons added to every slot. */
const board = document.querySelector('[data-sortable-url]');
if (board) {
  const lists = [...board.querySelectorAll('[data-sortable]')];
  const token = document.querySelector('meta[name="csrf-token"]').content;
  let dragged = null;

  const save = () => {
    const order = {};
    lists.forEach((ul) => { order[ul.dataset.part] = [...ul.querySelectorAll('[data-placement]')].map((li) => Number(li.dataset.placement)); });
    fetch(board.dataset.sortableUrl, { method: 'PUT', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify({ order }) })
      .then((r) => { if (!r.ok) throw new Error(); })
      .catch(() => { alert('ذخیرهٔ چیدمان انجام نشد؛ صفحه را دوباره بارگذاری کنید.'); });
  };

  board.querySelectorAll('[data-placement][draggable]').forEach((li) => {
    li.addEventListener('dragstart', (e) => { dragged = li; li.classList.add('is-dragging'); e.dataTransfer.setData('text/plain', 'placement'); });
    li.addEventListener('dragend', () => { li.classList.remove('is-dragging'); dragged = null; save(); });
    ['up', 'down'].forEach((dir) => {
      const b = document.createElement('button');
      b.type = 'button'; b.className = 'adm-iconbtn'; b.textContent = dir === 'up' ? '▲' : '▼';
      b.setAttribute('aria-label', dir === 'up' ? 'بالا' : 'پایین');
      b.addEventListener('click', () => {
        const other = dir === 'up' ? li.previousElementSibling : li.nextElementSibling;
        if (other) { dir === 'up' ? other.before(li) : other.after(li); save(); }
      });
      li.append(b);
    });
  });

  lists.forEach((ul) => {
    ul.addEventListener('dragover', (e) => {
      e.preventDefault();
      if (!dragged) return;
      const after = [...ul.querySelectorAll('[data-placement]:not(.is-dragging)')].find((li) => e.clientY < li.getBoundingClientRect().top + li.offsetHeight / 2);
      after ? after.before(dragged) : ul.append(dragged);
    });
    // A module type dragged from the palette: create a new module of that type in this part.
    ul.addEventListener('drop', (e) => {
      const t = e.dataTransfer.getData('text/plain');
      const form = document.querySelector('[data-drop-form]');
      if (!form || !t.startsWith('type:')) return;
      e.preventDefault();
      form.elements.part_key.value = ul.dataset.part;
      form.elements.type_key.value = t.slice(5);
      form.submit();
    });
  });
  document.querySelectorAll('[data-palette-type]').forEach((li) => li.addEventListener('dragstart', (e) => e.dataTransfer.setData('text/plain', 'type:' + li.dataset.paletteType)));
}

/* - [data-dialog-open="id"] opens that <dialog> (the gear of a module). [data-add-part="key"] opens the add dialog for that part. */
document.querySelectorAll('[data-dialog-open]').forEach((b) => b.addEventListener('click', () => document.getElementById(b.dataset.dialogOpen).showModal()));
document.querySelectorAll('[data-add-part]').forEach((b) => b.addEventListener('click', () => {
  const d = document.getElementById('adm-add');
  d.querySelectorAll('[name=part_key]').forEach((i) => { i.value = b.dataset.addPart; });
  d.querySelector('[data-add-part-name]').textContent = b.dataset.addPart;
  d.showModal();
}));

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
    row.addEventListener('dragstart', (e) => { if (e.target !== row) return; dragged = row; row.classList.add('is-dragging'); });
    row.addEventListener('dragend', () => { row.classList.remove('is-dragging'); dragged = null; });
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
    tab.classList.toggle('has-error', !!panel.querySelector('.adm-error'));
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
  const failing = panels.findIndex((p) => p.querySelector('.adm-error'));
  show(failing >= 0 ? failing : Math.max(wanted, 0));
  box.classList.add('is-ready');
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
const ask = (text, then) => {
  confirmBox.querySelector('[data-confirm-text]').textContent = text;
  confirmBox.addEventListener('close', () => { if (confirmBox.returnValue === 'ok') then(); }, { once: true });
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
const sendDelete = (action) => {
  const form = document.createElement('form');
  form.method = 'post'; form.action = action;
  [['_token', document.querySelector('meta[name="csrf-token"]').content], ['_method', 'DELETE']].forEach(([name, value]) => form.append(Object.assign(document.createElement('input'), { type: 'hidden', name, value })));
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
  dialog.querySelector('[data-pick-first]')?.click();
  dialog.showModal();
};
document.querySelectorAll('[data-ctx]').forEach((row) => {
  row.addEventListener('contextmenu', (e) => { e.preventDefault(); openCtx(row, e.clientX, e.clientY); });
  row.querySelector('[data-ctx-open]')?.addEventListener('click', (e) => { const r = e.currentTarget.getBoundingClientRect(); openCtx(row, r.left, r.bottom); });
});
document.addEventListener('click', (e) => { if (!ctx.contains(e.target) && !e.target.closest('[data-ctx-open]')) closeCtx(); });
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeCtx(); });
addEventListener('scroll', closeCtx, true);

/* - [data-tree-toggle] (tree rows): folds/unfolds the children of one item. */
document.querySelectorAll('[data-tree-toggle]').forEach((b) => b.addEventListener('click', () => b.closest('.adm-tree-item').classList.toggle('is-closed')));

/* - [data-dialog-close]: closes the dialog around the button without submitting. */
document.querySelectorAll('[data-dialog-close]').forEach((b) => b.addEventListener('click', () => b.closest('dialog').close()));

/* - [data-attachments] (components/admin/attachments): sortable attached files with previews and a library to add from.
     The order of the <li> is the order submitted (attachments[]); a picked image can be the featured one (featured_id). */
document.querySelectorAll('[data-attachments]').forEach((box) => {
  const list = box.querySelector('[data-attach-list]');
  const empty = box.querySelector('[data-attach-empty]');
  const open = box.querySelector('[data-attach-open]');
  const library = box.querySelector('[data-attach-library]');
  const grid = box.querySelector('[data-attach-grid]');
  const search = box.querySelector('[data-attach-search]');
  const kind = box.querySelector('[data-attach-kind]');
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
    const res = await fetch(`${box.dataset.pickerUrl}?kind=${encodeURIComponent(kind.value)}&q=${encodeURIComponent(search.value)}`, { headers: { Accept: 'application/json' } });
    const items = res.ok ? await res.json() : [];
    grid.replaceChildren(...items.map((item) => {
      const b = document.createElement('button');
      b.type = 'button'; b.className = 'adm-media-pick-item';
      if (item.thumb) { const img = document.createElement('img'); img.src = item.thumb; img.alt = ''; b.append(img); } else { b.append(Object.assign(document.createElement('span'), { textContent: item.kind })); }
      b.append(Object.assign(document.createElement('span'), { textContent: item.name }));
      b.addEventListener('click', () => add(item));
      return b;
    }));
    if (!items.length) grid.textContent = 'موردی پیدا نشد.';
  };
  let timer;
  search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(load, 250); });
  kind.addEventListener('change', load);
  open.hidden = false; // without JS the library cannot load, so the button stays hidden
  open.addEventListener('click', () => { library.hidden = !library.hidden; if (!library.hidden) load(); });
});
