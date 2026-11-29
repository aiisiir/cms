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

/* - [data-copy]: copies the given text (e.g. a module shortcode) to the clipboard. */
document.querySelectorAll('[data-copy]').forEach((button) => {
  button.addEventListener('click', async () => {
    const label = button.textContent;
    try { await navigator.clipboard.writeText(button.dataset.copy); button.textContent = 'کپی شد ✓'; } catch { button.textContent = 'کپی نشد'; }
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
