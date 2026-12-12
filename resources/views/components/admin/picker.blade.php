{{--
    Searchable multiple choice (replaces <select multiple>): a search box, a list of checkboxes and the
    chosen items shown as removable chips.

    Used by : admin/pages/form (categories); any later form that needs several choices.
    Props   : name (field name, sent as name[]), label, options (list of [id, label]), selected (list of ids).
    Calls   : public/admin/admin.js adds the search and the chips. WITHOUT JavaScript it is still a plain
              list of checkboxes, so nothing breaks.
--}}
@props(['name', 'label', 'options', 'selected' => []])
<fieldset class="adm-picker" data-picker>
  <legend>{{ $label }}</legend>
  @can ('categories.manage')<button type="button" class="adm-btn-ghost" data-embed="category" data-embed-url="{{ route('admin.categories.create', ['embed' => 1]) }}" title="درج سریع دسته"><x-admin.icon name="plus" />دستهٔ جدید</button>@endcan
  <div class="adm-chips" data-chips aria-live="polite"></div>
  <input type="search" class="adm-picker-search" data-search placeholder="جست‌وجو…" aria-label="جست‌وجو در {{ $label }}">
  <ul class="adm-picker-list">
    @forelse ($options as $option)
      <li data-label="{{ $option['label'] }}">
        <label><input type="checkbox" name="{{ $name }}[]" value="{{ $option['id'] }}" @checked(in_array($option['id'], array_map('intval', $selected), true))> {{ $option['label'] }}</label>
      </li>
    @empty
      <li>گزینه‌ای وجود ندارد.</li>
    @endforelse
  </ul>
</fieldset>
