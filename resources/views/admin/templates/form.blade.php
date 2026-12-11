{{--
    Create / edit a template (super admin).

    Called by : App\Http\Controllers\Admin\TemplateAdminController::create()/edit()
    Extends   : admin.layout.  Data: template, revisions, headRows (head items as panel rows), pages (for preview).  Calls: components/admin/head-items, admin/partials/{toolbar,form-foot,siblings}. Tabs: [data-tabs].
    Posts to  : admin.templates.store / .update / .destroy.  Includes: admin.partials.revisions.  Preview: admin.templates.preview.
--}}
@extends('admin.layout')
@section('title', $template->exists ? 'ویرایش قالب: '.$template->title : 'قالب جدید')
@section('aside')
@include('admin.partials.siblings', ['title' => 'قالب‌ها', 'items' => $siblings, 'current' => $template->id, 'create' => route('admin.templates.create')])
@endsection
@section('content')
@include('admin.partials.toolbar', [
  'form' => 'template-form', 'back' => route('admin.templates'),
  'duplicate' => $template->exists ? route('admin.templates.duplicate', $template) : null,
  'delete' => $template->exists ? [route('admin.templates.destroy', $template), 'قالب حذف شود؟ اگر صفحه‌ای از آن استفاده کند حذف نمی‌شود.'] : null,
])
<div class="adm-card" data-tabs>
<form method="post" id="template-form" action="{{ $template->exists ? route('admin.templates.update', $template) : route('admin.templates.store') }}" class="adm-form adm-form-wide">
  @csrf @if ($template->exists) @method('PUT') @endif
  <div class="adm-form" data-tab="اطلاعات" data-tab-icon="layout-template">
    <label class="adm-field">عنوان<input name="title" value="{{ old('title', $template->title) }}" required maxlength="255">@error('title')<span class="adm-error">{{ $message }}</span>@enderror</label>
    <label class="adm-field">نام<input name="name" value="{{ old('name', $template->name) }}" required maxlength="100">@error('name')<span class="adm-error">{{ $message }}</span>@enderror</label>
    <label class="adm-field">نوع قالب
      <select name="mode">
        <option value="body" @selected(old('mode', $template->mode ?? 'body') === 'body')>آیتم‌های سربرگ (متن قالب بدنهٔ صفحه است؛ سیستم &lt;head&gt; را از آیتم‌ها می‌سازد)</option>
        <option value="document" @selected(old('mode', $template->mode) === 'document')>قالب HTML کامل (از doctype تا &lt;/html&gt; را خودتان می‌نویسید؛ سئو، OpenGraph، CSS و JS با شما)</option>
      </select></label>
    <label class="adm-field">متن قالب (جای ماژول‌ها: <bdi dir="ltr">[{PART_name}]</bdi>)<textarea name="html" class="adm-code" rows="14" required>{{ old('html', $template->html) }}</textarea>@error('html')<span class="adm-error">{{ $message }}</span>@enderror</label>
    <p class="adm-hint">در «قالب HTML کامل» فقط CSS/JS نمای ماژول‌ها به سند اضافه می‌شود؛ آیتم‌های سربرگ و CSS/JS قالب استفاده نمی‌شوند.</p>
  </div>
  <div class="adm-form" data-tab="آیتم‌های سربرگ" data-tab-icon="globe">
    <p>صفحه می‌تواند آیتم هم‌هویت را override کند؛ title اولویت اول عنوان است.</p>
    <x-admin.head-items name="head_items" :rows="$headRows" :tags="App\Support\TemplateHead::tags(false)" />
    @error('head_items')<span class="adm-error">{{ $message }}</span>@enderror
  </div>
  <div class="adm-form" data-tab="CSS و JS" data-tab-icon="palette">
    <label class="adm-check"><input type="checkbox" name="css_enabled" value="1" @checked(old('css_enabled', $template->css_enabled ?? true))> چاپ CSS قالب</label>
    <label class="adm-field">CSS<textarea name="css" class="adm-code">{{ old('css', $template->css) }}</textarea></label>
    <label class="adm-check"><input type="checkbox" name="js_enabled" value="1" @checked(old('js_enabled', $template->js_enabled ?? true))> چاپ JS قالب</label>
    <label class="adm-field">JS<textarea name="js" class="adm-code">{{ old('js', $template->js) }}</textarea></label>
  </div>
  @include('admin.partials.form-foot', ['back' => route('admin.templates')])
</form>
@if ($template->exists)
<div data-tab="پیش‌نمایش" data-tab-icon="eye">
  <form method="get" action="{{ route('admin.templates.preview', $template) }}" target="_blank" class="adm-filter">
    <label class="adm-field">پیش‌نمایش نسخهٔ ذخیره‌شده با محتوای صفحهٔ
      <select name="page"><option value="">(بدون صفحه — بخش‌های خالی)</option>@foreach ($pages as $p)<option value="{{ $p->id }}">{{ $p->title ?: $p->name }}</option>@endforeach</select></label>
    <button type="submit" class="adm-btn"><x-admin.icon name="eye" />پیش‌نمایش</button>
  </form>
</div>
<div data-tab="نسخه‌ها" data-tab-icon="history">
  @include('admin.partials.revisions', ['revisions' => $revisions, 'restoreRoute' => 'admin.templates.restore', 'item' => $template])
</div>
@endif
</div>
@endsection
