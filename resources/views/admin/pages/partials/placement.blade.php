{{--
    One module card on the layout screen.

    Included by : admin/pages/layout.blade.php (inside each part and in the "ناپیدا" block)
    Data        : item (App\Admin\PageLayout item), page, hidden (true inside the "ناپیدا" block), partKeys (hidden cards only), views (for the gear popup)
    Calls       : nothing. Forms post to admin.modules.quick (gear, on/off), admin.pages.layout.destroy / .move.
    Removing a card only takes the module off THIS page (confirm first); the module itself stays.
--}}
@php($canModules = auth()->user()?->can('modules.manage'))
<li class="adm-slot @if ($hidden) adm-is-hidden @endif @if (! $item['enabled']) adm-is-disabled @endif" data-placement="{{ $item['id'] }}" @unless ($hidden) draggable="true" @endunless>
  <span class="adm-slot-type" title="{{ $item['type'] }}"><x-admin.icon :name="$item['icon']" /></span>
  <span class="adm-slot-title">{{ $item['title'] }}</span>
  <span class="adm-badge" dir="ltr">#{{ $item['module_id'] }}</span>
  @if ($hidden)<span class="adm-badge adm-badge-hidden">ناپیدا</span>@endif
  @unless ($item['enabled'])<span class="adm-badge adm-badge-disabled">غیرفعال</span>@endunless
  <span class="adm-slot-actions">
    @if ($canModules)
      <form method="post" action="{{ route('admin.modules.quick', $item['module_id']) }}" class="adm-inline">
        @csrf @method('PUT')
        <input type="hidden" name="is_enabled" value="{{ $item['enabled'] ? 0 : 1 }}">
        <button type="submit" class="adm-iconbtn" title="{{ $item['enabled'] ? 'غیرفعال کردن ماژول' : 'فعال کردن ماژول' }}" aria-label="{{ $item['enabled'] ? 'غیرفعال کردن ماژول' : 'فعال کردن ماژول' }}"><x-admin.icon :name="$item['enabled'] ? 'toggle-right' : 'toggle-left'" /></button>
      </form>
      <button type="button" class="adm-iconbtn" data-dialog-open="adm-gear-{{ $item['id'] }}" title="تنظیمات ماژول" aria-label="تنظیمات ماژول"><x-admin.icon name="settings" /></button>
    @endif
    <button type="button" class="adm-iconbtn" data-copy="{{ $item['shortcode'] }}" title="کپی کد {{ $item['shortcode'] }}" aria-label="کپی کد ماژول"><x-admin.icon name="copy" /></button>
    <form method="post" action="{{ route('admin.pages.layout.destroy', [$page, $item['id']]) }}" class="adm-inline">
      @csrf @method('DELETE')
      <button type="submit" class="adm-iconbtn is-danger" data-confirm="«{{ $item['title'] }}» از این صفحه برداشته شود؟ (خود ماژول حذف نمی‌شود)" title="برداشتن از این صفحه" aria-label="برداشتن از این صفحه"><x-admin.icon name="trash-2" /></button>
    </form>
  </span>
  @if ($hidden)
    <form method="post" action="{{ route('admin.pages.layout.move', [$page, $item['id']]) }}" class="adm-inline">
      @csrf
      <select name="part_key" required aria-label="انتقال به بخش">@foreach ($partKeys as $key)<option value="{{ $key }}">{{ $key }}</option>@endforeach</select>
      <button type="submit" class="adm-btn adm-btn-quiet">انتقال</button>
    </form>
  @endif
  @if ($canModules)
  <dialog class="adm-dialog" id="adm-gear-{{ $item['id'] }}" aria-label="تنظیمات ماژول">
    <form method="post" action="{{ route('admin.modules.quick', $item['module_id']) }}" class="adm-dialog-box adm-form">
      @csrf @method('PUT')
      <h2 class="adm-part-title">تنظیمات ماژول #{{ $item['module_id'] }} ({{ $item['type'] }})</h2>
      <label class="adm-field">عنوان<input name="title" value="{{ $item['title'] }}" maxlength="255"></label>
      <input type="hidden" name="show_title" value="0"><label class="adm-check"><input type="checkbox" name="show_title" value="1" @checked($item['show_title'])> نمایش عنوان</label>
      <input type="hidden" name="show_date" value="0"><label class="adm-check"><input type="checkbox" name="show_date" value="1" @checked($item['show_date'])> نمایش تاریخ رکوردها</label>
      <label class="adm-field">تعداد رکورد (خالی = همه)<input type="number" name="record_limit" min="1" max="1000" value="{{ $item['record_limit'] }}" dir="ltr"></label>
      <label class="adm-field">نما
        <select name="view_id"><option value="">پیش‌فرض نوع ماژول</option>@foreach ($views as $v)@if ($v->module_type === null || $v->module_type === $item['type_key'])<option value="{{ $v->id }}" @selected($item['view_id'] === $v->id)>{{ $v->title }}</option>@endif @endforeach</select></label>
      <label class="adm-field">آیکن‌ها (هر خط یک آیکن؛ <bdi dir="ltr">|off</bdi> = پنهان)<textarea name="icons" class="adm-code" rows="2" dir="ltr">{{ $item['icons'] }}</textarea></label>
      <p><a href="{{ route('admin.modules.edit', $item['module_id']) }}">همهٔ تنظیمات ماژول (دسته‌بندی، تنظیمات نما)…</a></p>
      <div class="adm-actions"><button type="submit" class="adm-btn"><x-admin.icon name="save" />ذخیره</button><button type="button" class="adm-btn adm-btn-quiet" data-dialog-close>انصراف</button></div>
    </form>
  </dialog>
  @endif
</li>
