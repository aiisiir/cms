{{--
    Create / edit a template (super admin).

    Called by : App\Http\Controllers\Admin\TemplateAdminController::create()/edit()
    Extends   : admin.layout.  Data: template, revisions, links (external_links as text lines), pages (for preview).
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
  <label class="adm-field">HTML بدنه (جای ماژول‌ها: <bdi dir="ltr">[{PART_name}]</bdi>)<textarea name="html" class="adm-code" required>{{ old('html', $template->html) }}</textarea>@error('html')<span class="adm-error">{{ $message }}</span>@enderror</label>
  <label class="adm-field">سربرگ (head)<textarea name="head" class="adm-code">{{ old('head', $template->head) }}</textarea></label>
  <label class="adm-field">CSS<textarea name="css" class="adm-code">{{ old('css', $template->css) }}</textarea></label>
  <label class="adm-field">JS<textarea name="js" class="adm-code">{{ old('js', $template->js) }}</textarea></label>
  <label class="adm-field">پیوندهای بیرونی (هر خط: <bdi dir="ltr">style https://… یا script https://… defer</bdi>)<textarea name="external_links" class="adm-code">{{ old('external_links', $links) }}</textarea>@error('external_links')<span class="adm-error">{{ $message }}</span>@enderror</label>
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
