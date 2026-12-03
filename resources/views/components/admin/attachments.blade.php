{{--
    Attached files of a content item: previews in a sortable list (drag, or the up/down buttons), one of the images
    can be the featured image, and files are added from the media library (search + kind filter, loaded from admin.media.picker).

    Used by : admin/records/form (tab "رسانه‌ها").  Props: items (list of [id, name, kind, thumb] in saved order), featured (id or null).
    Submits : attachments[] (ids in the order shown) and featured_id.  public/admin/admin.js [data-attachments] does the rest;
    without JavaScript the saved files stay as they are.
--}}
@props(['items' => [], 'featured' => null])
<div class="adm-attach" data-attachments data-picker-url="{{ route('admin.media.picker') }}">
  <ul class="adm-attach-list" data-attach-list>
    @foreach ($items as $item)
    <li class="adm-attach-item" data-id="{{ $item['id'] }}" data-kind="{{ $item['kind'] }}" draggable="true">
      <x-admin.icon name="grip-vertical" />
      @if ($item['thumb'])<img src="{{ $item['thumb'] }}" alt="" width="64" height="64" loading="lazy">@else<span class="adm-tile-type" dir="ltr">{{ $item['kind'] }}</span>@endif
      <span class="adm-attach-name">{{ $item['name'] }}</span>
      <input type="hidden" name="attachments[]" value="{{ $item['id'] }}">
      @if ($item['kind'] === 'image')<label class="adm-check"><input type="radio" name="featured_id" value="{{ $item['id'] }}" @checked((int) $featured === $item['id'])> شاخص</label>@endif
      <button type="button" class="adm-iconbtn" data-attach-up aria-label="بالا"><x-admin.icon name="chevron-up" /></button>
      <button type="button" class="adm-iconbtn" data-attach-down aria-label="پایین"><x-admin.icon name="chevron-down" /></button>
      <button type="button" class="adm-iconbtn is-danger" data-attach-remove aria-label="حذف از پیوست‌ها"><x-admin.icon name="x" /></button>
    </li>
    @endforeach
  </ul>
  <p class="adm-tree-meta" data-attach-empty @if ($items) hidden @endif>هنوز فایلی پیوست نشده است.</p>
  <button type="button" class="adm-btn-ghost" data-attach-open hidden><x-admin.icon name="image" />افزودن از کتابخانهٔ رسانه</button>
  <div class="adm-attach-library" data-attach-library hidden>
    <div class="adm-media-pick-bar"><input type="search" placeholder="جست‌وجو" aria-label="جست‌وجو" data-attach-search><select aria-label="نوع" data-attach-kind><option value="">همه</option><option value="image">تصویر</option><option value="video">ویدیو</option><option value="audio">صوت</option><option value="file">سند</option></select></div>
    <div class="adm-media-pick-grid" data-attach-grid></div>
  </div>
</div>
