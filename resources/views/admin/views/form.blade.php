{{--
    Create / edit a module view (super admin). A preset is shown read-only: duplicate it to change it.

    Called by : App\Http\Controllers\Admin\ViewAdminController::create()/edit()
    Extends   : admin.layout.  Data: view, revisions, types, modules (for preview).
    Posts to  : admin.views.store / .update / .destroy.  Includes: admin.partials.{toolbar,form-foot,siblings,revisions}. Tabs: [data-tabs].  Preview: admin.views.preview.
--}}
@extends('admin.layout')
@section('title', $view->exists ? 'ویرایش نما: '.$view->title : 'نمای جدید')
@section('aside')
@include('admin.partials.siblings', ['title' => 'نماها', 'items' => $siblings, 'current' => $view->id, 'create' => route('admin.views.create')])
@endsection
@section('content')
@include('admin.partials.toolbar', [
  'form' => 'view-form', 'back' => route('admin.views'),
  'duplicate' => $view->exists ? route('admin.views.duplicate', $view) : null,
  'delete' => $view->exists && ! $view->is_preset ? [route('admin.views.destroy', $view), $usedBy ? 'این نما در این ماژول‌ها استفاده می‌شود: '.implode('، ', $usedBy).'. با حذف، آن‌ها به نمای پیش‌فرض نوعشان برمی‌گردند. حذف شود؟' : 'نما حذف شود؟'] : null,
])
@error('preset')<p class="adm-error" role="alert">{{ $message }}</p>@enderror
@if ($view->is_preset)<p>این نمای آماده است و ویرایش نمی‌شود؛ از فهرست «کپی» بگیرید.</p>@endif
<div class="adm-card" data-tabs>
<form method="post" id="view-form" action="{{ $view->exists ? route('admin.views.update', $view) : route('admin.views.store') }}" class="adm-form adm-form-wide">
  @csrf @if ($view->exists) @method('PUT') @endif
  <fieldset @disabled($view->is_preset) class="adm-form adm-fieldset-plain">
    <div class="adm-form" data-tab="اطلاعات" data-tab-icon="eye">
      <label class="adm-field">عنوان<input name="title" value="{{ old('title', $view->title) }}" required maxlength="255">@error('title')<span class="adm-error">{{ $message }}</span>@enderror</label>
      <label class="adm-field">نام<input name="name" value="{{ old('name', $view->name) }}" required maxlength="100">@error('name')<span class="adm-error">{{ $message }}</span>@enderror</label>
      <label class="adm-field">نوع ماژول
        <select name="module_type"><option value="">همه</option>@foreach ($types as $t)<option value="{{ $t }}" @selected(old('module_type', $view->module_type) === $t)>{{ $t }}</option>@endforeach</select></label>
    </div>
    <div class="adm-form" data-tab="Mustache" data-tab-icon="file-text">
      <label class="adm-field">قالب نما (Mustache)<textarea name="html" class="adm-code" required>{{ old('html', $view->html) }}</textarea>@error('html')<span class="adm-error">{{ $message }}</span>@enderror</label>
    </div>
    <div class="adm-form" data-tab="تنظیمات نما" data-tab-icon="settings">
      <label class="adm-field">تنظیمات نما (JSON؛ در فرم ماژول نمایش داده می‌شود و در Mustache به‌شکل <bdi dir="ltr">@{{settings.key}}</bdi> است)<textarea name="settings_schema" class="adm-code" rows="6" placeholder='[{"key":"columns","label":"ستون‌ها","type":"number","default":3}]'>{{ old('settings_schema', $view->settings_schema ? json_encode($view->settings_schema, JSON_UNESCAPED_UNICODE) : '') }}</textarea>@error('settings_schema')<span class="adm-error">{{ $message }}</span>@enderror</label>
    </div>
    <div class="adm-form" data-tab="CSS و JS" data-tab-icon="palette">
      <label class="adm-field">CSS<textarea name="css" class="adm-code">{{ old('css', $view->css) }}</textarea></label>
      <label class="adm-field">JS<textarea name="js" class="adm-code">{{ old('js', $view->js) }}</textarea></label>
    </div>
  </fieldset>
  @unless ($view->is_preset)@include('admin.partials.form-foot', ['back' => route('admin.views')])@endunless
</form>
@if ($view->exists)
<div data-tab="پیش‌نمایش" data-tab-icon="eye">
  <form method="get" action="{{ route('admin.views.preview', $view) }}" target="_blank" class="adm-filter">
    <label class="adm-field">پیش‌نمایش نسخهٔ ذخیره‌شده با داده‌های ماژول
      <select name="module" required>@foreach ($modules as $m)<option value="{{ $m->id }}">#{{ $m->id }} {{ $m->title }} ({{ $m->type_key }})</option>@endforeach</select></label>
    <button type="submit" class="adm-btn"><x-admin.icon name="eye" />پیش‌نمایش</button>
  </form>
</div>
<div data-tab="نسخه‌ها" data-tab-icon="history">
  @include('admin.partials.revisions', ['revisions' => $revisions, 'restoreRoute' => 'admin.views.restore', 'item' => $view])
</div>
@endif
</div>
@endsection
