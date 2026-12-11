{{--
    Attached files of a content item: previews in a sortable list (drag, or the up/down buttons), one of the images
    can be the featured image, and files are added by uploading right here (they attach themselves) or from the media library popup (tabs per kind + contains-search, loaded from admin.media.picker).

    Used by : admin/records/form (tab "رسانه‌ها").  Props: items (list of [id, name, kind, thumb] in saved order), featured (id or null).
    Submits : attachments[] (ids in the order shown) and featured_id.  public/admin/admin.js [data-attachments] does the rest;
    without JavaScript the saved files stay as they are.
--}}
@props(['items' => [], 'featured' => null])
<div class="adm-attach" data-attachments data-picker-url="{{ route('admin.media.picker') }}" data-upload-url="{{ route('admin.media.store') }}">
  <div class="adm-attach-bar" data-attach-tools hidden>
    <button type="button" class="adm-btn-ghost" data-attach-open><x-admin.icon name="image" />افزودن از کتابخانه</button>
    <label class="adm-btn-ghost"><x-admin.icon name="upload" />بارگذاری فایل جدید<input type="file" multiple hidden data-attach-upload></label>
    <span class="adm-hint" data-attach-note role="status"></span>
  </div>
  <ul class="adm-attach-list" data-attach-list>
    @foreach ($items as $item)
    <li class="adm-attach-item" data-id="{{ $item['id'] }}" data-kind="{{ $item['kind'] }}" draggable="true">
      <x-admin.icon name="grip-vertical" />
      @if ($item['thumb'])<img src="{{ $item['thumb'] }}" alt="" width="64" height="64" loading="lazy">@else<span class="adm-tile-type" dir="ltr">{{ $item['kind'] }}</span>@endif
      <span class="adm-attach-name">{{ $item['name'] }}</span>
      <input type="hidden" name="attachments[]" value="{{ $item['id'] }}">
      <label class="adm-check" title="خاموش = روی رکورد می‌ماند ولی به نما داده نمی‌شود"><input type="checkbox" name="visible[]" value="{{ $item['id'] }}" @checked($item['visible'] ?? true)> نمایش</label>
      @if ($item['kind'] === 'image')<label class="adm-check"><input type="radio" name="featured_id" value="{{ $item['id'] }}" @checked((int) $featured === $item['id'])> شاخص</label>@endif
      <button type="button" class="adm-iconbtn" data-attach-up aria-label="بالا"><x-admin.icon name="chevron-up" /></button>
      <button type="button" class="adm-iconbtn" data-attach-down aria-label="پایین"><x-admin.icon name="chevron-down" /></button>
      <button type="button" class="adm-iconbtn is-danger" data-attach-remove aria-label="حذف از پیوست‌ها"><x-admin.icon name="x" /></button>
    </li>
    @endforeach
  </ul>
  <p class="adm-hint" data-attach-empty @if ($items) hidden @endif>هنوز فایلی پیوست نشده است.</p>
  <dialog class="adm-dialog adm-library" data-attach-library aria-label="کتابخانهٔ رسانه">
    <div class="adm-dialog-box">
      <div class="adm-library-tabs" role="tablist" data-attach-kinds>
        @foreach (['' => 'همه', 'image' => 'تصاویر', 'video' => 'ویدیوها', 'audio' => 'موسیقی', 'file' => 'اسناد'] as $k => $label)<button type="button" role="tab" class="adm-tab" data-kind="{{ $k }}" aria-selected="{{ $k === '' ? 'true' : 'false' }}">{{ $label }}</button>@endforeach
      </div>
      <input type="search" class="adm-library-search" placeholder="جست‌وجو در نام، عنوان و متن جایگزین…" aria-label="جست‌وجو" data-attach-search>
      <div class="adm-media-pick-grid" data-attach-grid></div>
      <div class="adm-actions"><button type="button" class="adm-btn" data-attach-confirm disabled><x-admin.icon name="plus" />افزودن انتخاب‌شده‌ها</button><button type="button" class="adm-btn adm-btn-quiet" data-dialog-close>بستن</button></div>
    </div>
  </dialog>
</div>
