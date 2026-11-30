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
    li.addEventListener('dragstart', () => { dragged = li; li.classList.add('is-dragging'); });
    li.addEventListener('dragend', () => { li.classList.remove('is-dragging'); dragged = null; save(); });
    ['up', 'down'].forEach((dir) => {
      const b = document.createElement('button');
      b.type = 'button'; b.className = 'adm-btn adm-btn-quiet'; b.textContent = dir === 'up' ? '▲' : '▼';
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
  });
}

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

/* - [data-rows] (head items manager): "add item" clones the <template> with the next row number. */
document.querySelectorAll('[data-rows]').forEach((box) => {
  const add = box.querySelector('[data-row-add]');
  const template = box.querySelector('[data-row-template]');
  if (!add || !template) return;
  add.hidden = false; // without JS the button stays hidden and the page offers two empty rows
  add.addEventListener('click', () => {
    const next = box.querySelectorAll('[data-row]').length;
    add.before(template.content.cloneNode(true));
    box.querySelectorAll('[data-row]')[next].querySelectorAll('[name]').forEach((field) => { field.name = field.name.replace('__i__', next); });
  });
});
