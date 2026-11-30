{{--
    Head items manager («آیتم‌های سربرگ»): one row per <head> item (type + attributes + content).

    Used by : admin/templates/form (all types), admin/pages/form (SEO-safe types only).
    Props   : name (field name, rows are sent as name[i][tag|attrs|text]), rows (existing items as rows, see App\Support\TemplateHead::toRows),
              tags (allowed types).
    Calls   : public/admin/admin.js ([data-rows]) clones the <template> for "add item". WITHOUT JavaScript two empty rows are
              offered, so nothing breaks. The server (TemplateHead::fromRows) validates every row.
--}}
@props(['name', 'rows' => [], 'tags'])
@php($labels = ['title' => 'عنوان (title)', 'meta' => 'meta', 'link' => 'link', 'style' => 'style (کد CSS)', 'script' => 'script (src یا کد)', 'jsonld' => 'JSON-LD (داده ساخت‌یافته)'])
@php($rows = [...(is_array(old($name)) ? array_values(old($name)) : $rows), ['tag' => '', 'attrs' => '', 'text' => ''], ['tag' => '', 'attrs' => '', 'text' => '']])
<div class="adm-head-items" data-rows>
  <p class="adm-hint">ویژگی‌ها در یک خط: <bdi dir="ltr">name=viewport content="width=device-width, initial-scale=1"</bdi> — برای title، style، script درون‌خطی و JSON-LD متن را در «محتوا» بنویسید. ردیف خالی نادیده گرفته می‌شود.</p>
  @foreach ($rows as $i => $row)
    <div class="adm-head-row" data-row>
      <select name="{{ $name }}[{{ $i }}][tag]" aria-label="نوع">
        <option value="">— نوع —</option>
        @foreach ($tags as $t)<option value="{{ $t }}" @selected(($row['tag'] ?? '') === $t)>{{ $labels[$t] }}</option>@endforeach
      </select>
      <input name="{{ $name }}[{{ $i }}][attrs]" value="{{ ($row['attrs'] ?? '') }}" dir="ltr" placeholder="ویژگی‌ها" aria-label="ویژگی‌ها" maxlength="1000">
      <textarea name="{{ $name }}[{{ $i }}][text]" class="adm-code" rows="2" placeholder="محتوا" aria-label="محتوا">{{ ($row['text'] ?? '') }}</textarea>
    </div>
  @endforeach
  <template data-row-template>
    <div class="adm-head-row" data-row>
      <select name="{{ $name }}[__i__][tag]" aria-label="نوع"><option value="">— نوع —</option>@foreach ($tags as $t)<option value="{{ $t }}">{{ $labels[$t] }}</option>@endforeach</select>
      <input name="{{ $name }}[__i__][attrs]" dir="ltr" placeholder="ویژگی‌ها" aria-label="ویژگی‌ها" maxlength="1000">
      <textarea name="{{ $name }}[__i__][text]" class="adm-code" rows="2" placeholder="محتوا" aria-label="محتوا"></textarea>
    </div>
  </template>
  <button type="button" class="adm-btn adm-btn-quiet" data-row-add hidden>افزودن آیتم</button>
</div>
