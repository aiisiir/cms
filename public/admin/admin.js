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
