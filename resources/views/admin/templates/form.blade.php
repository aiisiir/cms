{{--
    Create / edit a template (super admin).

    Called by : App\Http\Controllers\Admin\TemplateAdminController::create()/edit()
    Extends   : admin.layout.  Data: template, revisions, headRows (head items as panel rows), pages (for preview).  Calls: components/admin/head-items.
    Posts to  : admin.templates.store / .update / .destroy.  Includes: admin.partials.revisions.  Preview: admin.templates.preview.
--}}
@extends('admin.layout')
@section('title', $template->exists ? 'ویرایش قالب: '.$template->title : 'قالب جدید')
@section('content')
@if (session('status'))<p class="adm-ok" role="status">{{ session('status') }}</p>@endif
<form method="post" action="{{ $template->exists ? route('admin.templates.update', $template) : route('admin.templates.store') }}" class="adm-card adm-form">
  @csrf @if ($template->exists) @method('PUT') @endif
  <label class="adm-field">عنوان<input name="title" value="{{ old('title', $template->title) }}" required maxlength="255">@error('title')<span class="adm-error">{{ $message }}</span>@enderror</label>
  <label class="adm-field">نام (انگلیسی)<input name="name" value="{{ old('name', $template->name) }}" required maxlength="100" dir="ltr">@error('name')<span class="adm-error">{{ $message }}</span>@enderror</label>
  <label class="adm-field">نوع قالب
    <select name="mode">
      <option value="body" @selected(old('mode', $template->mode ?? 'body') === 'body')>آیتم‌های سربرگ (متن قالب بدنهٔ صفحه است؛ سیستم &lt;head&gt; را از آیتم‌ها می‌سازد)</option>
      <option value="document" @selected(old('mode', $template->mode) === 'document')>قالب HTML کامل (از doctype تا &lt;/html&gt; را خودتان می‌نویسید؛ سئو، OpenGraph، CSS و JS با شما)</option>
    </select></label>
  <label class="adm-field">متن قالب (جای ماژول‌ها: <bdi dir="ltr">[{PART_name}]</bdi>)<textarea name="html" class="adm-code" required>{{ old('html', $template->html) }}</textarea>@error('html')<span class="adm-error">{{ $message }}</span>@enderror</label>
  <p class="adm-hint">در «قالب HTML کامل» فقط CSS/JS نمای ماژول‌ها به سند اضافه می‌شود؛ آیتم‌های سربرگ و CSS/JS زیر استفاده نمی‌شوند.</p>
  <fieldset class="adm-card"><legend>آیتم‌های سربرگ (صفحه می‌تواند آیتم هم‌هویت را override کند؛ title اولویت اول عنوان است)</legend>
    <x-admin.head-items name="head_items" :rows="$headRows" :tags="App\Support\TemplateHead::tags(false)" />
    @error('head_items')<span class="adm-error">{{ $message }}</span>@enderror
  </fieldset>
  <label><input type="checkbox" name="css_enabled" value="1" @checked(old('css_enabled', $template->css_enabled ?? true))> چاپ CSS قالب</label>
  <label class="adm-field">CSS<textarea name="css" class="adm-code">{{ old('css', $template->css) }}</textarea></label>
  <label><input type="checkbox" name="js_enabled" value="1" @checked(old('js_enabled', $template->js_enabled ?? true))> چاپ JS قالب</label>
  <label class="adm-field">JS<textarea name="js" class="adm-code">{{ old('js', $template->js) }}</textarea></label>
  <div class="adm-actions"><button type="submit" class="adm-btn">ذخیره</button> <a href="{{ route('admin.templates') }}">بازگشت</a></div>
</form>
@if ($template->exists)
<form method="get" action="{{ route('admin.templates.preview', $template) }}" target="_blank" class="adm-card adm-filter">
  <label class="adm-field">پیش‌نمایش نسخهٔ ذخیره‌شده با محتوای صفحهٔ
    <select name="page"><option value="">(بدون صفحه — بخش‌های خالی)</option>@foreach ($pages as $p)<option value="{{ $p->id }}">{{ $p->title ?: $p->name }}</option>@endforeach</select></label>
  <button type="submit" class="adm-btn">پیش‌نمایش</button>
</form>
<details class="adm-card">
  <summary>حذف قالب</summary>
  @error('delete')<p class="adm-error" role="alert">{{ $message }}</p>@enderror
  <form method="post" action="{{ route('admin.templates.destroy', $template) }}">@csrf @method('DELETE')<button type="submit" class="adm-btn adm-btn-danger">حذف</button></form>
</details>
@include('admin.partials.revisions', ['revisions' => $revisions, 'restoreRoute' => 'admin.templates.restore', 'item' => $template])
@endif
@endsection
