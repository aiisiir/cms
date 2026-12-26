/* Layout screen (admin/pages/layout.blade.php). Loaded only there.
   Everything is delegated on <main>, because every action swaps the page content (no reload, no jump):
   - forms with data-ajax are sent with fetch; the redirect target (this same screen) is parsed and replaces <main>'s content
   - [data-dialog-open="id"], [data-add-part="key"][data-add-mode="new|existing"]: dialogs
   - drag a card inside/between parts, or use ▲▼ -> one PUT with the whole arrangement
   - drag a type from the palette into a part -> a new module is created there
   Without scripts the same forms post normally and the page reloads. */
const main = document.querySelector('.adm-main');
const token = document.querySelector('meta[name="csrf-token"]').content;
let dragged = null;

const swap = async (res) => {
  const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
  const next = doc.querySelector('.adm-main');
  if (!next) { location.reload(); return; }
  const y = window.scrollY;
  main.replaceChildren(...next.childNodes);
  document.querySelectorAll('[data-toast]').forEach((t) => t.remove());
  const toast = doc.querySelector('[data-toast]');
  if (toast) { document.body.append(toast); window.admToast?.(document.body); }
  window.admPickers?.(main);
  window.admSwitches?.(main);
  window.admRequired?.(main);
  window.scrollTo(0, y);
};
const send = (url, init) => {
  window.admBusy?.(true);
  return fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }, ...init }).then(swap).catch(() => alert('انجام نشد؛ اتصال را بررسی کنید و دوباره تلاش کنید.')).finally(() => window.admBusy?.(false));
};

main.addEventListener('submit', (e) => {
  const form = e.target.closest('form[data-ajax]');
  if (!form) return;
  e.preventDefault();
  const data = new FormData(form, e.submitter); // e.submitter keeps the clicked button's name/value (the module type)
  form.closest('dialog')?.close();
  send(form.action, { method: 'POST', body: data });
});

main.addEventListener('click', (e) => {
  const rename = e.target.closest('[data-rename]');
  if (rename) { // pencil turns the title into a field and itself into a tick; the tick saves (Enter saves, Esc cancels)
    const form = rename.closest('.adm-rename');
    if (form.classList.contains('is-editing')) { form.requestSubmit(); return; }
    const field = form.querySelector('input');
    form.classList.add('is-editing'); field.hidden = false; field.focus(); field.select();
    field.addEventListener('keydown', (k) => { if (k.key === 'Escape') { form.classList.remove('is-editing'); field.hidden = true; field.value = field.defaultValue; } });
    return;
  }
  const open = e.target.closest('[data-dialog-open]');
  if (open) { document.getElementById(open.dataset.dialogOpen).showModal(); return; }
  const add = e.target.closest('[data-add-part]');
  if (add) {
    const d = document.getElementById('adm-add');
    d.querySelectorAll('[name=part_key]').forEach((i) => { i.value = add.dataset.addPart; });
    d.querySelector('[data-add-part-name]').textContent = add.dataset.addPart;
    d.querySelectorAll('[data-mode]').forEach((f) => { f.hidden = f.dataset.mode !== add.dataset.addMode; });
    d.showModal();
    return;
  }
  const move = e.target.closest('[data-move]');
  if (move) {
    const li = move.closest('[data-placement]');
    const other = move.dataset.move === 'up' ? li.previousElementSibling : li.nextElementSibling;
    if (other) { move.dataset.move === 'up' ? other.before(li) : other.after(li); saveOrder(); }
  }
});

const saveOrder = () => {
  const board = main.querySelector('[data-sortable-url]');
  const order = {};
  board.querySelectorAll('[data-sortable]').forEach((ul) => { order[ul.dataset.part] = [...ul.querySelectorAll('[data-placement]')].map((li) => Number(li.dataset.placement)); });
  fetch(board.dataset.sortableUrl, { method: 'PUT', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify({ order }) })
    .then((r) => { if (!r.ok) throw new Error(); })
    .catch(() => alert('ذخیرهٔ چیدمان انجام نشد؛ صفحه را دوباره بارگذاری کنید.'));
};

document.addEventListener('dragstart', (e) => {
  const li = e.target.closest?.('[data-placement][draggable]');
  const type = e.target.closest?.('[data-palette-type]');
  if (li) { dragged = li; li.classList.add('is-dragging'); e.dataTransfer.setData('text/plain', 'placement'); }
  else if (type) e.dataTransfer.setData('text/plain', 'type:' + type.dataset.paletteType);
});
document.addEventListener('dragend', () => {
  if (!dragged) return;
  dragged.classList.remove('is-dragging');
  dragged = null;
  saveOrder();
});
document.addEventListener('dragover', (e) => {
  const ul = e.target.closest?.('[data-sortable]');
  if (!ul) return;
  e.preventDefault();
  if (!dragged) return;
  const after = [...ul.querySelectorAll('[data-placement]:not(.is-dragging)')].find((li) => e.clientY < li.getBoundingClientRect().top + li.offsetHeight / 2);
  after ? after.before(dragged) : ul.append(dragged);
});
document.addEventListener('drop', (e) => {
  const ul = e.target.closest?.('[data-sortable]');
  const t = e.dataTransfer.getData('text/plain');
  const form = main.querySelector('[data-drop-form]');
  if (!ul || !form || !t.startsWith('type:')) return;
  e.preventDefault();
  form.elements.part_key.value = ul.dataset.part;
  form.elements.type_key.value = t.slice(5);
  send(form.action, { method: 'POST', body: new FormData(form) });
});

/* Quick record entry (form[data-import]): JSON + optional zip go up with fetch; the answer (a count or a list of errors) shows inside the dialog, nothing reloads. */
main.addEventListener('submit', async (e) => {
  const form = e.target.closest('form[data-import]');
  if (!form) return;
  e.preventDefault();
  const list = form.querySelector('[data-import-errors]');
  const button = form.querySelector('button[type=submit]');
  list.hidden = true;
  button.disabled = true;
  try {
    const res = await fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
    const body = await res.json().catch(() => ({}));
    if (res.ok) { // done: clear the form, close the dialog, say it in a toast (warnings under the message)
      form.querySelector('textarea').value = ''; form.querySelector('input[type=file]').value = '';
      form.closest('dialog').close();
      const toast = Object.assign(document.createElement('div'), { className: 'adm-toast', role: 'status' });
      toast.dataset.toast = '';
      toast.append(Object.assign(document.createElement('span'), {}));
      toast.firstChild.append(Object.assign(document.createElement('div'), { textContent: '✓ ' + body.message }), ...(body.warnings || []).map((w) => Object.assign(document.createElement('div'), { className: 'adm-warn', textContent: '⚠ ' + w })));
      toast.append(Object.assign(document.createElement('button'), { type: 'button', className: 'adm-iconbtn', ariaLabel: 'بستن', textContent: '×' }));
      toast.lastChild.dataset.toastClose = '';
      document.querySelectorAll('[data-toast]').forEach((t) => t.remove());
      document.body.append(toast); window.admToast?.(document.body);
      return;
    }
    const errors = Array.isArray(body.errors) ? body.errors : Object.values(body.errors || {}).flat();
    list.replaceChildren(...(errors.length ? errors : [res.status === 413 ? 'حجم zip از post_max_size این سرور بیشتر است.' : 'انجام نشد؛ دوباره تلاش کنید.']).map((t) => Object.assign(document.createElement('li'), { textContent: t })));
    list.hidden = false;
  } catch { list.replaceChildren(Object.assign(document.createElement('li'), { textContent: 'اتصال قطع شد؛ چیزی ساخته نشد.' })); list.hidden = false; } finally { button.disabled = false; }
});
