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
  @include('admin.partials.form-foot', ['back' => route('admin.dashboard')])
</form>
</div>
@endsection
