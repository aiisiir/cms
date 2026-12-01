{{--
    Create / edit a module view (super admin). A preset is shown read-only: duplicate it to change it.

    Called by : App\Http\Controllers\Admin\ViewAdminController::create()/edit()
    Extends   : admin.layout.  Data: view, revisions, types, kinds, modules (for preview).
    Posts to  : admin.views.store / .update / .destroy.  Includes: admin.partials.revisions.  Preview: admin.views.preview.
--}}
@extends('admin.layout')
@section('title', $view->exists ? 'ویرایش نما: '.$view->title : 'نمای جدید')
@section('content')
@if (session('status'))<p class="adm-ok" role="status">{{ session('status') }}</p>@endif
@error('preset')<p class="adm-error" role="alert">{{ $message }}</p>@enderror
@if ($view->is_preset)<p>این نمای آماده است و ویرایش نمی‌شود؛ از فهرست «کپی» بگیرید.</p>@endif
<form method="post" action="{{ $view->exists ? route('admin.views.update', $view) : route('admin.views.store') }}" class="adm-card adm-form">
  @csrf @if ($view->exists) @method('PUT') @endif
  <fieldset @disabled($view->is_preset) class="adm-form">
    <label class="adm-field">عنوان<input name="title" value="{{ old('title', $view->title) }}" required maxlength="255">@error('title')<span class="adm-error">{{ $message }}</span>@enderror</label>
    <label class="adm-field">نام (انگلیسی)<input name="name" value="{{ old('name', $view->name) }}" required maxlength="100" dir="ltr">@error('name')<span class="adm-error">{{ $message }}</span>@enderror</label>
    <label class="adm-field">نوع نما (list: چیدمان در صفحه‌ها؛ content: صفحهٔ محتوای یک رکورد؛ archive: آرشیو؛ print: چاپ یک رکورد)
      <select name="kind" required>@foreach ($kinds as $k)<option value="{{ $k }}" @selected(old('kind', $view->kind ?? 'list') === $k)>{{ $k }}</option>@endforeach</select>@error('kind')<span class="adm-error">{{ $message }}</span>@enderror</label>
    <label class="adm-field">نوع ماژول
      <select name="module_type"><option value="">همه</option>@foreach ($types as $t)<option value="{{ $t }}" @selected(old('module_type', $view->module_type) === $t)>{{ $t }}</option>@endforeach</select></label>
    <label class="adm-field">Mustache<textarea name="html" class="adm-code" required>{{ old('html', $view->html) }}</textarea>@error('html')<span class="adm-error">{{ $message }}</span>@enderror</label>
    <label class="adm-field">تنظیمات نما (JSON؛ در فرم ماژول نمایش داده می‌شود و در Mustache به‌شکل <bdi dir="ltr">{{ '{{settings.key}}' }}</bdi> است)<textarea name="settings_schema" class="adm-code" rows="4" placeholder='[{"key":"columns","label":"ستون‌ها","type":"number","default":3}]'>{{ old('settings_schema', $view->settings_schema ? json_encode($view->settings_schema, JSON_UNESCAPED_UNICODE) : '') }}</textarea>@error('settings_schema')<span class="adm-error">{{ $message }}</span>@enderror</label>
    <label class="adm-field">CSS<textarea name="css" class="adm-code">{{ old('css', $view->css) }}</textarea></label>
    <label class="adm-field">JS<textarea name="js" class="adm-code">{{ old('js', $view->js) }}</textarea></label>
  </fieldset>
  @unless ($view->is_preset)<div class="adm-actions"><button type="submit" class="adm-btn">ذخیره</button> <a href="{{ route('admin.views') }}">بازگشت</a></div>@endunless
</form>
@if ($view->exists)
<form method="get" action="{{ route('admin.views.preview', $view) }}" target="_blank" class="adm-card adm-filter">
  <label class="adm-field">پیش‌نمایش نسخهٔ ذخیره‌شده با داده‌های ماژول
    <select name="module" required>@foreach ($modules as $m)<option value="{{ $m->id }}">#{{ $m->id }} {{ $m->title }} ({{ $m->type_key }})</option>@endforeach</select></label>
  @if (in_array($view->kind, ['content', 'print'], true))<label class="adm-field">شناسهٔ رکورد (خالی = اولین رکورد ماژول)<input name="record" type="number" min="1" dir="ltr"></label>@endif
  <button type="submit" class="adm-btn">پیش‌نمایش</button>
</form>
@unless ($view->is_preset)
<details class="adm-card">
  <summary>حذف نما</summary>
  @error('delete')<p class="adm-error" role="alert">{{ $message }}</p>@enderror
  <form method="post" action="{{ route('admin.views.destroy', $view) }}">@csrf @method('DELETE')<button type="submit" class="adm-btn adm-btn-danger">حذف</button></form>
</details>
@endunless
@include('admin.partials.revisions', ['revisions' => $revisions, 'restoreRoute' => 'admin.views.restore', 'item' => $view])
@endif
@endsection
