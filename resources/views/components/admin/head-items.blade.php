{{--
    Head items manager («آیتم‌های سربرگ»): paste complete HTML tags, get a list you can drag to reorder, switch off or delete.

    Used by : admin/templates/form (all types), admin/pages/form (SEO-safe types only).
    Props   : name (field name; rows are sent as name[i][tag|attrs|text|enabled] IN THE ORDER SHOWN), rows (existing items as rows,
              see App\Support\TemplateHead::toRows), tags (allowed types).
    Calls   : public/admin/admin.js ([data-head-items]): parses the pasted tags in the browser (DOMParser, nothing is run),
              drag & drop, add/remove. WITHOUT JavaScript the saved rows stay editable and one empty row is offered.
              The server (TemplateHead::fromRows) validates every row again: the browser is never trusted.
--}}
@props(['name', 'rows' => [], 'tags'])
@php($labels = ['title' => 'عنوان (title)', 'meta' => 'meta', 'link' => 'link', 'style' => 'style (کد CSS)', 'script' => 'script (src یا کد)', 'jsonld' => 'JSON-LD (داده ساخت‌یافته)'])
@php($rows = [...(is_array(old($name)) ? array_values(old($name)) : $rows), ...(count($rows) ? [] : [['tag' => '', 'attrs' => '', 'text' => '', 'enabled' => true]])])
<div class="adm-head-items" data-head-items data-tags="{{ implode(',', $tags) }}">
  <label class="adm-field">تگ‌های HTML را اینجا بچسبانید (چند تگ هم مجاز است)
    <textarea class="adm-code" rows="4" dir="ltr" placeholder='<meta name="robots" content="index, follow">' data-head-paste></textarea>
  </label>
  <div class="adm-toolbar"><button type="button" class="adm-btn" data-head-import hidden><x-admin.icon name="plus" />افزودن به لیست</button><span class="adm-error" data-head-note role="status"></span></div>

  <ul class="adm-head-list" data-head-list>
  @foreach ($rows as $i => $row)
    <li class="adm-head-row" data-row draggable="true">
      <x-admin.icon name="grip-vertical" />
      <label class="adm-check" title="فعال/غیرفعال"><input type="checkbox" name="{{ $name }}[{{ $i }}][enabled]" value="1" @checked($row['enabled'] ?? true)> فعال</label>
      <select name="{{ $name }}[{{ $i }}][tag]" aria-label="نوع">
        <option value="">— نوع —</option>
        @foreach ($tags as $t)<option value="{{ $t }}" @selected(($row['tag'] ?? '') === $t)>{{ $labels[$t] }}</option>@endforeach
      </select>
      <input name="{{ $name }}[{{ $i }}][attrs]" value="{{ $row['attrs'] ?? '' }}" dir="ltr" placeholder="ویژگی‌ها: name=robots content=noindex" aria-label="ویژگی‌ها" maxlength="1000">
      <textarea name="{{ $name }}[{{ $i }}][text]" class="adm-code" rows="1" placeholder="محتوا (برای title، style، script و JSON-LD)" aria-label="محتوا">{{ $row['text'] ?? '' }}</textarea>
      <button type="button" class="adm-iconbtn is-danger" data-row-remove aria-label="حذف آیتم" title="حذف"><x-admin.icon name="trash-2" /></button>
    </li>
  @endforeach
  </ul>
  <template data-row-template>
    <li class="adm-head-row" data-row draggable="true">
      <x-admin.icon name="grip-vertical" />
      <label class="adm-check" title="فعال/غیرفعال"><input type="checkbox" name="{{ $name }}[__i__][enabled]" value="1" checked> فعال</label>
      <select name="{{ $name }}[__i__][tag]" aria-label="نوع"><option value="">— نوع —</option>@foreach ($tags as $t)<option value="{{ $t }}">{{ $labels[$t] }}</option>@endforeach</select>
      <input name="{{ $name }}[__i__][attrs]" dir="ltr" placeholder="ویژگی‌ها: name=robots content=noindex" aria-label="ویژگی‌ها" maxlength="1000">
      <textarea name="{{ $name }}[__i__][text]" class="adm-code" rows="1" placeholder="محتوا (برای title، style، script و JSON-LD)" aria-label="محتوا"></textarea>
      <button type="button" class="adm-iconbtn is-danger" data-row-remove aria-label="حذف آیتم" title="حذف"><x-admin.icon name="trash-2" /></button>
    </li>
  </template>
  <button type="button" class="adm-btn-ghost" data-row-add hidden><x-admin.icon name="plus" />ردیف خالی</button>
</div>
