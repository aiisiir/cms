{{--
    One module card on the layout screen.

    Included by : admin/pages/layout.blade.php (inside each part and in the "ناپیدا" block)
    Data        : item (App\Admin\PageLayout item), page, hidden (true inside the "ناپیدا" block), partKeys (hidden cards only), views, categoryOptions.
    Posts to    : admin.modules.quick (on/off, gear, categories), admin.pages.layout.duplicate / .destroy / .move  (all data-ajax).
    Looks       : switched-off module = struck-through title + eye-off icon; "show title" off = muted title + eye-off icon (the module still prints).
    Removing a card only takes the module off THIS page (confirm first); the module itself stays.
--}}
@php($canModules = auth()->user()?->can('modules.manage'))
@php($sharedNames = collect($item['shared_with'])->pluck('title')->implode('، '))
<li class="adm-slot @if ($item['shared_with']) adm-is-shared @endif @if ($hidden) adm-is-hidden @endif @if (! $item['enabled']) adm-is-disabled @endif" data-placement="{{ $item['id'] }}" @unless ($hidden) draggable="true" @endunless>
  <span class="adm-slot-type" title="{{ $item['type'] }}"><x-admin.icon :name="$item['icon']" /></span>
  <span class="adm-slot-title @unless ($item['show_title']) is-untitled @endunless">
    <span class="adm-slot-text">{{ $item['title'] }}
    @if (! $item['enabled'])<span class="adm-slot-flag" title="ماژول خاموش است و در صفحه دیده نمی‌شود"><x-admin.icon name="eye-off" /></span>
    @elseif (! $item['show_title'])<span class="adm-slot-flag" title="عنوان این ماژول در صفحه نمایش داده نمی‌شود"><x-admin.icon name="eye-off" /></span>@endif</span>
    @if ($canModules && ! $hidden)<form method="post" action="{{ route('admin.modules.quick', $item['module_id']) }}" class="adm-rename" data-ajax>@csrf @method('PUT')<input name="title" value="{{ $item['title'] }}" maxlength="255" aria-label="عنوان" hidden><button type="button" class="adm-iconbtn" data-rename title="تغییر عنوان" aria-label="تغییر عنوان"><x-admin.icon name="pencil" /><x-admin.icon name="check" /></button></form>@endif
  </span>
  @if ($item['shared_with'])<span class="adm-badge adm-badge-shared" title="این ماژول مشترک است؛ تغییرش در این صفحه‌ها هم دیده می‌شود: {{ $sharedNames }}"><x-admin.icon name="link" />مشترک با {{ count($item['shared_with']) }} صفحه</span>@endif
  <span class="adm-slot-meta" dir="ltr">{{ $item['type_key'] }} #{{ $item['module_id'] }}</span>
  @if ($hidden)<span class="adm-badge adm-badge-hidden">ناپیدا</span>@endif
  <span class="adm-slot-actions">
    @unless ($hidden)
      <button type="button" class="adm-iconbtn" data-move="up" title="بالا" aria-label="بالا"><x-admin.icon name="chevron-up" /></button>
      <button type="button" class="adm-iconbtn" data-move="down" title="پایین" aria-label="پایین"><x-admin.icon name="chevron-down" /></button>
    @endunless
    @can('records.manage')<a class="adm-iconbtn" href="{{ route('admin.records.create', ['type' => $item['type_key'], 'categories' => $item['category_ids']]) }}" title="درج رکورد برای این ماژول" aria-label="درج رکورد برای این ماژول"><x-admin.icon name="plus" /></a>
    <button type="button" class="adm-iconbtn" data-dialog-open="adm-import-{{ $item['id'] }}" title="درج سریع رکورد با JSON" aria-label="درج سریع رکورد با JSON"><x-admin.icon name="file-json" /></button>@endcan
    @if ($canModules)
      <form method="post" action="{{ route('admin.modules.quick', $item['module_id']) }}" class="adm-inline" data-ajax>
        @csrf @method('PUT')
        <input type="hidden" name="is_enabled" value="{{ $item['enabled'] ? 0 : 1 }}">
        <button type="submit" class="adm-iconbtn" title="{{ $item['enabled'] ? 'خاموش کردن ماژول' : 'روشن کردن ماژول' }}" aria-label="{{ $item['enabled'] ? 'خاموش کردن ماژول' : 'روشن کردن ماژول' }}"><x-admin.icon :name="$item['enabled'] ? 'toggle-right' : 'toggle-left'" /></button>
      </form>
      <button type="button" class="adm-iconbtn" data-dialog-open="adm-cats-{{ $item['id'] }}" title="دسته‌بندی ماژول{{ $item['category_ids'] ? ' ('.count($item['category_ids']).')' : '' }}" aria-label="دسته‌بندی ماژول"><x-admin.icon name="tag" />@if ($item['category_ids'])<span class="adm-count">{{ count($item['category_ids']) }}</span>@endif</button>
      <button type="button" class="adm-iconbtn" data-dialog-open="adm-gear-{{ $item['id'] }}" title="تنظیمات ماژول" aria-label="تنظیمات ماژول"><x-admin.icon name="settings" /></button>
      <form method="post" action="{{ route('admin.pages.layout.duplicate', [$page, $item['id']]) }}" class="adm-inline" data-ajax>
        @csrf
        <button type="submit" class="adm-iconbtn" data-confirm="از «{{ $item['title'] }}» یک ماژول مستقل جدید ساخته شود؟" title="تکثیر ماژول (نسخهٔ مستقل)" aria-label="تکثیر ماژول"><x-admin.icon name="copy" /></button>
      </form>
    @endif
    <form method="post" action="{{ route('admin.pages.layout.destroy', [$page, $item['id']]) }}" class="adm-inline" data-ajax>
      @csrf @method('DELETE')
      <button type="submit" class="adm-iconbtn is-danger" data-confirm="«{{ $item['title'] }}» از این صفحه برداشته شود؟ (خود ماژول حذف نمی‌شود)" title="برداشتن از این صفحه" aria-label="برداشتن از این صفحه"><x-admin.icon name="trash-2" /></button>
    </form>
  </span>
  @if ($hidden)
    <form method="post" action="{{ route('admin.pages.layout.move', [$page, $item['id']]) }}" class="adm-inline" data-ajax>
      @csrf
      <select name="part_key" required aria-label="انتقال به بخش">@foreach ($partKeys as $key)<option value="{{ $key }}">{{ $key }}</option>@endforeach</select>
      <button type="submit" class="adm-btn adm-btn-quiet">انتقال</button>
    </form>
  @endif
  @can('records.manage')
  <dialog class="adm-dialog" id="adm-import-{{ $item['id'] }}" aria-label="درج سریع رکورد">
    <form method="post" action="{{ route('admin.records.import', $item['module_id']) }}" enctype="multipart/form-data" class="adm-dialog-box adm-form" data-import>
      @csrf
      <input type="hidden" name="page_id" value="{{ $page->id }}">
      <h2 class="adm-part-title">درج سریع رکورد در «{{ $item['title'] }}» <button type="button" class="adm-iconbtn" data-dialog-open="adm-import-help-{{ $item['id'] }}" title="راهنما و نمونهٔ کامل" aria-label="راهنما"><x-admin.icon name="info" /></button></h2>
      <label class="adm-field">JSON رکوردها<textarea name="json" class="adm-code" rows="8" dir="ltr" spellcheck="false" required placeholder='{"records": [ … ]}'></textarea></label>
      <label class="adm-field">فایل zip متعلقات (اختیاری)<input type="file" name="zip" accept=".zip,application/zip"></label>
      <ul class="adm-error-list" data-import-errors hidden></ul>
      <div class="adm-actions"><button type="submit" class="adm-btn"><x-admin.icon name="upload" />درج</button><button type="button" class="adm-btn adm-btn-quiet" data-dialog-close>بستن</button></div>
    </form>
  </dialog>
  <dialog class="adm-dialog" id="adm-import-help-{{ $item['id'] }}" aria-label="راهنمای درج سریع">
    <div class="adm-dialog-box">
      @php($sample = json_encode(\App\Services\RecordImporter::sample($item['type_key']), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
      <p>هر رکورد در دستهٔ این ماژول و به زبان همین صفحه ساخته می‌شود. فقط <bdi dir="ltr">name</bdi> (یا <bdi dir="ltr">title</bdi>) اجباری است{{ $item['type_key'] === 'link' ? '؛ برای پیوند، url هم اجباری است' : '' }}. <bdi dir="ltr">status</bdi>: <bdi dir="ltr">published</bdi> (پیش‌فرض) یا <bdi dir="ltr">draft</bdi>. <bdi dir="ltr">date</bdi>: <bdi dir="ltr">2026-12-26T10:30</bdi> یا <bdi dir="ltr">2026-12-26</bdi>.</p>
      <p>فایل‌ها: نام‌های <bdi dir="ltr">images</bdi> و <bdi dir="ltr">files</bdi> باید دقیقاً با نام فایل‌های داخل zip یکی باشد (همه در ریشهٔ zip، بدون پوشه). <bdi dir="ltr">featured</bdi> یکی از images است. فایلی که در JSON هست ولی در zip نیست: رکورد بدون آن ساخته می‌شود و هشدار می‌گیرید. فایلی که در zip هست ولی در JSON نیست: ذخیره نمی‌شود و دور ریخته می‌شود (با هشدار). عنوان و alt هر فایل از عنوان رکورد گرفته می‌شود.</p>
      <p>اگر هر بخش خطا داشته باشد هیچ رکوردی ساخته نمی‌شود و خطاها با شمارهٔ رکورد نشان داده می‌شوند. حداکثر {{ \App\Services\RecordImporter::MAX_RECORDS }} رکورد.</p>
      <pre class="adm-code" dir="ltr">{{ $sample }}</pre>
      <div class="adm-actions"><button type="button" class="adm-btn" data-copy="{{ $sample }}"><x-admin.icon name="clipboard" />کپی نمونه</button><button type="button" class="adm-btn adm-btn-quiet" data-dialog-close>بستن</button></div>
    </div>
  </dialog>
  @endcan
  @if ($canModules)
  <dialog class="adm-dialog" id="adm-cats-{{ $item['id'] }}" aria-label="دسته‌بندی ماژول">
    <form method="post" action="{{ route('admin.modules.quick', $item['module_id']) }}" class="adm-dialog-box adm-form" data-ajax>
      @csrf @method('PUT')
      <h2 class="adm-part-title">دسته‌بندی «{{ $item['title'] }}»</h2>
      <input type="hidden" name="categories_sent" value="1">
      <x-admin.picker name="categories" label="فقط رکوردهای این دسته‌ها نمایش داده شود (هیچ‌کدام = همهٔ رکوردهای این نوع)" :options="$categoryOptions" :selected="$item['category_ids']" />
      <div class="adm-actions"><button type="submit" class="adm-btn"><x-admin.icon name="save" />ذخیره</button><button type="button" class="adm-btn adm-btn-quiet" data-dialog-close>انصراف</button></div>
    </form>
  </dialog>
  <dialog class="adm-dialog" id="adm-gear-{{ $item['id'] }}" aria-label="تنظیمات ماژول">
    <form method="post" action="{{ route('admin.modules.quick', $item['module_id']) }}" class="adm-dialog-box adm-form" data-ajax>
      @csrf @method('PUT')
      <h2 class="adm-part-title">تنظیمات ماژول #{{ $item['module_id'] }} ({{ $item['type'] }})</h2>
      <label class="adm-field">عنوان<input name="title" value="{{ $item['title'] }}" maxlength="255"></label>
      <div class="adm-row">
        <input type="hidden" name="show_title" value="0"><label class="adm-check"><input type="checkbox" name="show_title" value="1" @checked($item['show_title'])> نمایش عنوان</label>
        <input type="hidden" name="show_date" value="0"><label class="adm-check"><input type="checkbox" name="show_date" value="1" @checked($item['show_date'])> نمایش تاریخ</label>
        <input type="hidden" name="attachments" value="0"><label class="adm-check"><input type="checkbox" name="attachments" value="1" @checked($item['attachments'])> نمایش پیوست‌ها</label>
      </div>
      <div class="adm-row">
        <label class="adm-field">تعداد رکورد (خالی = همه)<input type="number" name="record_limit" min="1" max="1000" value="{{ $item['record_limit'] }}" dir="ltr"></label>
        <label class="adm-field">نما
          <select name="view_id"><option value="">پیش‌فرض نوع ماژول</option>@foreach ($views as $v)@if ($v->module_type === null || $v->module_type === $item['type_key'])<option value="{{ $v->id }}" @selected($item['view_id'] === $v->id)>{{ $v->title }}</option>@endif @endforeach</select></label>
      </div>
      <label class="adm-field">آیکن‌ها <small>(هر خط یک آیکن؛ <bdi dir="ltr">|off</bdi> = پنهان)</small><textarea name="icons" class="adm-code" rows="1" dir="ltr">{{ $item['icons'] }}</textarea></label>
      @can('views.manage')@if ($item['view'])
      <div class="adm-field">
        <select data-switch aria-label="کد نما" class="adm-code-pick"><option value="">کد نما: بستن</option><option value="html">کد نما: Mustache</option><option value="css">کد نما: CSS</option><option value="js">کد نما: JS</option></select>
        @foreach (['html' => 'Mustache', 'css' => 'CSS', 'js' => 'JS'] as $part => $label)
        <textarea name="view_{{ $part }}" class="adm-code" rows="6" dir="ltr" spellcheck="false" aria-label="{{ $label }}" data-when="{{ $part }}" hidden @readonly($item['view']['preset'])>{{ $item['view'][$part] }}</textarea>
        @endforeach
        @if ($item['view']['preset'] || $item['view']['users'] > 1)
        <span class="adm-hint">{{ $item['view']['preset'] ? 'نمای آماده است و ویرایش نمی‌شود.' : 'این نما برای '.$item['view']['users'].' ماژول استفاده می‌شود؛ تغییر کد برای همه‌ی آن‌ها اعمال می‌شود.' }}</span>
        <details class="adm-own-view" data-own-view>
          <summary class="adm-btn adm-btn-quiet">اعمال نمای اختصاصی</summary>
          <fieldset disabled data-switch-scope>
            <input type="hidden" name="own_view" value="1">
            <label class="adm-field">نام نمای اختصاصی<input name="own_name" maxlength="255" value="{{ $page->title ?: $page->name }} - {{ $item['title'] }}"></label>
            <select data-switch aria-label="کد نمای اختصاصی" class="adm-code-pick"><option value="">کد نما: بستن</option><option value="html">کد نما: Mustache</option><option value="css">کد نما: CSS</option><option value="js">کد نما: JS</option></select>
            @foreach (['html' => 'Mustache', 'css' => 'CSS', 'js' => 'JS'] as $part => $label)
            <textarea name="own_{{ $part }}" class="adm-code" rows="6" dir="ltr" spellcheck="false" aria-label="{{ $label }}" data-when="{{ $part }}" hidden>{{ $item['view'][$part] }}</textarea>
            @endforeach
            <span class="adm-hint">با ذخیره، فقط همین ماژول یک نمای تازه (کپی از نمای فعلی با کدی که اینجا نوشتید) می‌گیرد؛ بقیه دست نمی‌خورند.</span>
          </fieldset>
        </details>
        @endif
      </div>
      @endif @endcan
      <small class="adm-hint">کد کوتاه برای درج در محتوای ماژول دیگر: <code dir="ltr">{{ $item['shortcode'] }}</code> <button type="button" class="adm-iconbtn" data-copy="{{ $item['shortcode'] }}" title="کپی کد" aria-label="کپی کد"><x-admin.icon name="clipboard" /></button></small>
      @if ($item['shared_with'])<p class="adm-hint">ماژول مشترک است؛ با تغییر آن، صفحه‌های زیر هم عوض می‌شوند: @foreach ($item['shared_with'] as $other)<a href="{{ route('admin.pages.layout', $other['id']) }}">{{ $other['title'] }}</a>{{ ! $loop->last ? '، ' : '' }}@endforeach</p>@endif
      <p><a href="{{ route('admin.modules.edit', $item['module_id']) }}">همهٔ تنظیمات ماژول…</a></p>
      <div class="adm-actions"><button type="submit" class="adm-btn"><x-admin.icon name="save" />ذخیره</button><button type="button" class="adm-btn adm-btn-quiet" data-dialog-close>انصراف</button></div>
    </form>
  </dialog>
  @endif
</li>
