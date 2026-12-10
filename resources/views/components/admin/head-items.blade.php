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
  <div class="adm-toolbar"><button type="button" class="adm-btn" data-head-import hidden><x-admin.icon name="plus" />افزودن به لیست</button><span class="adm-hint" data-head-note role="status"></span></div>

  <ul class="adm-head-list" data-head-list>
  @foreach ($rows as $i => $row)
    <li class="adm-head-row" data-row>
      <div class="adm-head-bar">
        <span class="adm-head-grip" data-grip title="بکشید تا ترتیب عوض شود"><x-admin.icon name="grip-vertical" /></span>
        <label class="adm-head-type">نوع آیتم
          <select name="{{ $name }}[{{ $i }}][tag]">
            <option value="">— انتخاب کنید —</option>
            @foreach ($tags as $t)<option value="{{ $t }}" @selected(($row['tag'] ?? '') === $t)>{{ $labels[$t] }}</option>@endforeach
          </select></label>
        <label class="adm-check" title="آیتم خاموش در لیست می‌ماند ولی در صفحه چاپ نمی‌شود"><input type="checkbox" name="{{ $name }}[{{ $i }}][enabled]" value="1" @checked($row['enabled'] ?? true)> فعال</label>
        <button type="button" class="adm-iconbtn is-danger" data-row-remove aria-label="حذف آیتم" title="حذف آیتم"><x-admin.icon name="trash-2" /></button>
      </div>
      <label class="adm-field">ویژگی‌ها <small>(مثال: <bdi dir="ltr">name=robots content="noindex, nofollow"</bdi>)</small>
        <input name="{{ $name }}[{{ $i }}][attrs]" value="{{ $row['attrs'] ?? '' }}" dir="ltr" class="adm-code" maxlength="1000"></label>
      <label class="adm-field">محتوا <small>(فقط برای title، style، script درون‌خطی و JSON-LD)</small>
        <textarea name="{{ $name }}[{{ $i }}][text]" class="adm-code" rows="2">{{ $row['text'] ?? '' }}</textarea></label>
    </li>
  @endforeach
  </ul>
  <template data-row-template>
    <li class="adm-head-row" data-row>
      <div class="adm-head-bar">
        <span class="adm-head-grip" data-grip title="بکشید تا ترتیب عوض شود"><x-admin.icon name="grip-vertical" /></span>
        <label class="adm-head-type">نوع آیتم
          <select name="{{ $name }}[__i__][tag]">
            <option value="">— انتخاب کنید —</option>
            @foreach ($tags as $t)<option value="{{ $t }}">{{ $labels[$t] }}</option>@endforeach
          </select></label>
        <label class="adm-check" title="آیتم خاموش در لیست می‌ماند ولی در صفحه چاپ نمی‌شود"><input type="checkbox" name="{{ $name }}[__i__][enabled]" value="1" checked> فعال</label>
        <button type="button" class="adm-iconbtn is-danger" data-row-remove aria-label="حذف آیتم" title="حذف آیتم"><x-admin.icon name="trash-2" /></button>
      </div>
      <label class="adm-field">ویژگی‌ها <small>(مثال: <bdi dir="ltr">name=robots content="noindex, nofollow"</bdi>)</small>
        <input name="{{ $name }}[__i__][attrs]" value="" dir="ltr" class="adm-code" maxlength="1000"></label>
      <label class="adm-field">محتوا <small>(فقط برای title، style، script درون‌خطی و JSON-LD)</small>
        <textarea name="{{ $name }}[__i__][text]" class="adm-code" rows="2"></textarea></label>
    </li>
  </template>
  <button type="button" class="adm-btn-ghost" data-row-add hidden><x-admin.icon name="plus" />آیتم خالی</button>
</div>
