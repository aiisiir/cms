{{--
    Site settings: site info and the site's languages.

    Called by : App\Http\Controllers\Admin\SettingsController::edit()
    Extends   : admin.layout.  Data: site, locales.  Posts to: admin.settings.update.  Includes: admin.partials.{toolbar,form-foot}.
--}}
@extends('admin.layout')
@section('title', 'تنظیمات سایت')
@section('content')
@include('admin.partials.toolbar', ['form' => 'settings-form', 'back' => route('admin.dashboard')])
<div class="adm-card" data-tabs>
<form method="post" id="settings-form" action="{{ route('admin.settings.update') }}" class="adm-form adm-form-wide">
  @csrf @method('PUT')
  <div class="adm-form" data-tab="سایت" data-tab-icon="settings">
    <label class="adm-field">نام سایت<input name="name" value="{{ old('name', $site->name) }}" required maxlength="120">@error('name')<span class="adm-error">{{ $message }}</span>@enderror</label>
    <label class="adm-field">دامنه (اختیاری)<input name="domain" value="{{ old('domain', $site->domain) }}" maxlength="190" dir="ltr">@error('domain')<span class="adm-error">{{ $message }}</span>@enderror</label>
    <label class="adm-field">زبان پیش‌فرض
      <select name="default_language">@foreach ($locales as $l)<option value="{{ $l->code }}" @selected(old('default_language', $site->default_language) === $l->code)>{{ $l->name }} ({{ $l->code }})</option>@endforeach</select>
      @error('default_language')<span class="adm-error">{{ $message }}</span>@enderror</label>
    <label class="adm-check"><input type="checkbox" name="builder_css" value="1" @checked(old('builder_css', $site->builder_css))> CSS ستون‌بندی قالب‌های «صفحه‌ساز JSON» خودکار اضافه شود (برای همهٔ قالب‌ها؛ هر قالب جدا هم تیک خودش را دارد)</label>
    <label class="adm-check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $site->is_active))> سایت فعال</label>
  </div>
  <div class="adm-form" data-tab="زبان‌ها" data-tab-icon="globe">
    <table class="adm-table">
      <thead><tr><th>کد</th><th>نام</th><th>جهت</th><th>تقویم</th><th>فعال</th></tr></thead>
      <tbody>
      @foreach ($locales as $l)
        <tr>
          <td dir="ltr">{{ $l->code }}</td>
          <td><input name="locales[{{ $l->id }}][name]" value="{{ old('locales.'.$l->id.'.name', $l->name) }}" required maxlength="80" aria-label="نام"></td>
          <td><select name="locales[{{ $l->id }}][direction]" aria-label="جهت"><option value="rtl" @selected(old('locales.'.$l->id.'.direction', $l->direction) === 'rtl')>راست‌به‌چپ</option><option value="ltr" @selected(old('locales.'.$l->id.'.direction', $l->direction) === 'ltr')>چپ‌به‌راست</option></select></td>
          <td><select name="locales[{{ $l->id }}][calendar]" aria-label="تقویم"><option value="jalali" @selected(old('locales.'.$l->id.'.calendar', $l->calendar) === 'jalali')>شمسی</option><option value="gregorian" @selected(old('locales.'.$l->id.'.calendar', $l->calendar) === 'gregorian')>میلادی</option></select></td>
          <td><input type="checkbox" name="locales[{{ $l->id }}][is_active]" value="1" @checked(old('locales.'.$l->id.'.is_active', $l->is_active)) aria-label="فعال"></td>
        </tr>
      @endforeach
      </tbody>
    </table>
    @error('locales.*.name')<span class="adm-error">{{ $message }}</span>@enderror
    <h2 class="adm-part-title">افزودن زبان</h2>
    <label class="adm-field">کد (۲ یا ۳ حرف انگلیسی، مثل ar)<input name="new[code]" value="{{ old('new.code') }}" maxlength="3" dir="ltr">@error('new.code')<span class="adm-error">{{ $message }}</span>@enderror</label>
    <label class="adm-field">نام زبان<input name="new[name]" value="{{ old('new.name') }}" maxlength="80">@error('new.name')<span class="adm-error">{{ $message }}</span>@enderror</label>
    <label class="adm-field">جهت<select name="new[direction]"><option value="rtl">راست‌به‌چپ</option><option value="ltr">چپ‌به‌راست</option></select></label>
    <label class="adm-field">تقویم<select name="new[calendar]"><option value="jalali">شمسی</option><option value="gregorian">میلادی</option></select></label>
  </div>
  <div class="adm-form" data-tab="آپلود زیپ قالب" data-tab-icon="shield-check">
    <p class="adm-hint">قوانین استخراج زیپ متعلقات «قالب HTML کامل» (تصویر، css، js، فونت، ویدیو). زیپ در پوشهٔ موقت امن بررسی می‌شود و فقط فایل‌های سالم به <bdi dir="ltr">public/theme/نام‌قالب</bdi> می‌روند. هر مورد ردشده در گزارش خطاها و تاریخچه ثبت می‌شود.</p>
    <label class="adm-field">پسوندهای مجاز (با فاصله یا ویرگول جدا کنید)
      <textarea name="theme_allowed" rows="3" dir="ltr" class="adm-code">{{ old('theme_allowed', $site->theme_allowed ?? \App\Services\ThemeZip::DEFAULT_ALLOWED) }}</textarea>
      @error('theme_allowed')<span class="adm-error">{{ $message }}</span>@enderror
      <span class="adm-hint">فقط فایل‌هایی با این پسوند استخراج می‌شوند و محتوای واقعی‌شان (نه فقط پسوند) هم بررسی می‌شود. پسوند بدون بررسی محتوای تعریف‌شده (مثلاً wav) رد می‌شود. خالی = پیش‌فرض.</span>
    </label>
    <label class="adm-field">فهرست سیاه (پسوندهای ممنوع)
      <textarea name="theme_blocked" rows="4" dir="ltr" class="adm-code">{{ old('theme_blocked', $site->theme_blocked ?? \App\Services\ThemeZip::DEFAULT_BLOCKED) }}</textarea>
      @error('theme_blocked')<span class="adm-error">{{ $message }}</span>@enderror
      <span class="adm-hint">اگر هر بخشی از نام فایل (مثل a.php.jpg) یکی از این‌ها باشد، فایل استخراج نمی‌شود. این‌ها را هرگز نمی‌توان مجاز کرد: <bdi dir="ltr">{{ implode(' ', $themeFloor) }}</bdi></span>
    </label>
    <label class="adm-field">سقف حجم فایل زیپ (مگابایت، پیش از استخراج)
      <input type="number" name="theme_max_zip_mb" min="1" max="2048" value="{{ old('theme_max_zip_mb', $site->theme_max_zip_mb) }}" dir="ltr">@error('theme_max_zip_mb')<span class="adm-error">{{ $message }}</span>@enderror
      <span class="adm-hint">محدودیت PHP این سرور: <bdi dir="ltr">upload_max_filesize = {{ $phpLimits['upload_max_filesize'] }}</bdi> و <bdi dir="ltr">post_max_size = {{ $phpLimits['post_max_size'] }}</bdi>؛ عدد بالاتر از این‌ها اثری ندارد.</span>
    </label>
    <label class="adm-field">سقف حجم کل پس از استخراج (مگابایت)
      <input type="number" name="theme_max_unzipped_mb" min="1" max="8192" value="{{ old('theme_max_unzipped_mb', $site->theme_max_unzipped_mb) }}" dir="ltr">@error('theme_max_unzipped_mb')<span class="adm-error">{{ $message }}</span>@enderror
      <span class="adm-hint">هم اندازهٔ اعلام‌شده در زیپ و هم بایت‌هایی که واقعاً خوانده می‌شوند بررسی می‌شود (ضد zip bomb). <bdi dir="ltr">memory_limit = {{ $phpLimits['memory_limit'] }}</bdi>، <bdi dir="ltr">max_execution_time = {{ $phpLimits['max_execution_time'] }}</bdi>؛ استخراج جریانی است و حافظهٔ زیادی نمی‌گیرد.</span>
    </label>
    <label class="adm-field">سقف تعداد ورودی‌های زیپ
      <input type="number" name="theme_max_files" min="1" max="20000" value="{{ old('theme_max_files', $site->theme_max_files) }}" dir="ltr">@error('theme_max_files')<span class="adm-error">{{ $message }}</span>@enderror
    </label>
    <label class="adm-field">سقف عمق پوشه‌های تو در تو
      <input type="number" name="theme_max_depth" min="0" max="30" value="{{ old('theme_max_depth', $site->theme_max_depth) }}" dir="ltr">@error('theme_max_depth')<span class="adm-error">{{ $message }}</span>@enderror
    </label>
    <label class="adm-field">اگر مسیر <bdi dir="ltr">../</bdi> یا مسیر مطلق در زیپ بود
      <select name="theme_traversal">
        <option value="reject" @selected(old('theme_traversal', $site->theme_traversal) === 'reject')>کل زیپ رد شود (امن‌تر)</option>
        <option value="skip" @selected(old('theme_traversal', $site->theme_traversal) === 'skip')>فقط همان فایل رد شود و بقیه استخراج شوند</option>
      </select>
      <span class="adm-hint">در هر دو حالت هیچ فایلی بیرون از پوشهٔ قالب نوشته نمی‌شود. symlink و hard link همیشه کل زیپ را رد می‌کنند.</span>
    </label>
    @unless ($phpLimits['zip'])<p class="adm-error" role="alert">افزونهٔ zip در PHP این سرور فعال نیست؛ آپلود زیپ کار نمی‌کند.</p>@endunless
  </div>
  <div class="adm-form" data-tab="اسکریپت خارجی (CDN)" data-tab-icon="shield-alert">
    <p class="adm-hint">به‌صورت پیش‌فرض صفحه‌های سایت فقط اسکریپت‌های همین سایت را اجرا می‌کنند. اگر قالب شما از CDN اسکریپت می‌خواند (مثل jsDelivr)، هاستش را اینجا بنویسید.</p>
    <label class="adm-field">هاست‌های مجاز برای اسکریپت (هر خط یکی؛ مثل <bdi dir="ltr">cdn.jsdelivr.net</bdi> یا <bdi dir="ltr">*.example.com</bdi>)
      <textarea name="script_hosts" rows="3" dir="ltr" class="adm-code" data-danger="هشدار امنیتی: هر اسکریپتی که از این هاست‌ها بیاید در سایت شما با همهٔ دسترسی‌های صفحه اجرا می‌شود. اگر آن هاست هک شود یا فایل عوض شود، سایت و بازدیدکنندگان شما در خطر می‌افتند (سرقت اطلاعات، تبلیغ و بدافزار). فقط هاست‌هایی را اضافه کنید که کاملاً به آن‌ها اعتماد دارید و بهتر است فایل‌ها را داخل زیپ قالب بگذارید. این کار خطرناک است و مسئولیتش با شماست. ادامه می‌دهید؟" data-danger-confirm="confirm_script_hosts">{{ old('script_hosts', implode("\n", $site->scriptHosts())) }}</textarea>
      <input type="hidden" name="confirm_script_hosts" value="0">
      @error('script_hosts')<span class="adm-error">{{ $message }}</span>@enderror
      <span class="adm-hint">فقط نام هاست، بدون https و مسیر. خالی = فقط همین سایت. این تنظیم فقط برای صفحه‌های عمومی است، نه پنل. برداشتن هاست تأیید نمی‌خواهد.</span>
    </label>
  </div>
  @include('admin.partials.form-foot', ['back' => route('admin.dashboard')])
</form>
</div>
@endsection
