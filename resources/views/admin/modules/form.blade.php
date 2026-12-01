{{--
    Create / edit a module.

    Called by : App\Http\Controllers\Admin\ModuleAdminController::create()/edit()
    Extends   : admin.layout.  Data: module, types, views (id, title, kind, module_type), schemas (views' settings_schema), orders, iconsText, categoryOptions, categoryIds, pages (where it is placed).
    Posts to  : admin.modules.store / .update / .destroy.  Calls: components/admin/picker (categories); copy button and [data-view-select] in public/admin/admin.js.
--}}
@extends('admin.layout')
@section('title', $module->exists ? 'ویرایش ماژول #'.$module->id : 'ماژول جدید')
@section('content')
@if (session('status'))<p class="adm-ok" role="status">{{ session('status') }}</p>@endif
@if ($module->exists)
<p>کد جاسازی در محتوا: <code dir="ltr">[{MODULE_{{ $module->id }}}]</code> <button type="button" class="adm-btn adm-btn-quiet" data-copy="[{MODULE_{{ $module->id }}}]">کپی</button></p>
<p>پیش‌نمایش ماژول: @foreach (['list' => 'خانه', 'content' => 'محتوا', 'archive' => 'آرشیو', 'print' => 'چاپ'] as $k => $l)<a href="{{ route('admin.modules.preview', [$module, 'kind' => $k]) }}" target="_blank">{{ $l }}</a>@if (! $loop->last) · @endif @endforeach</p>
<p>این ماژول در صفحه‌های زیر قرار دارد: @forelse ($pages as $p)<a href="{{ route('admin.pages.layout', $p) }}">{{ $p->title ?: $p->name }}</a>@if (! $loop->last)، @endif @empty هیچ‌جا @endforelse</p>
@endif
<form method="post" action="{{ $module->exists ? route('admin.modules.update', $module) : route('admin.modules.store') }}" class="adm-card adm-form">
  @csrf @if ($module->exists) @method('PUT') @endif
  @if ($module->exists)
    <p>نوع: <bdi dir="ltr">{{ $module->type_key }}</bdi></p>
  @else
    <label class="adm-field">نوع<select name="type_key" required>@foreach ($types as $t)<option value="{{ $t }}" @selected(old('type_key') === $t)>{{ $t }}</option>@endforeach</select>@error('type_key')<span class="adm-error">{{ $message }}</span>@enderror</label>
  @endif
  <label class="adm-field">عنوان (اختیاری)<input name="title" value="{{ old('title', $module->title) }}" maxlength="255"></label>
  <label><input type="checkbox" name="show_title" value="1" @checked(old('show_title', $module->show_title))> نمایش عنوان</label>
  <label><input type="checkbox" name="is_enabled" value="1" @checked(old('is_enabled', $module->is_enabled))> فعال</label>
  <label><input type="checkbox" name="show_date" value="1" @checked(old('show_date', $module->show_date))> نمایش تاریخ رکوردها</label>
  <x-admin.picker name="categories" label="دسته‌بندی رکوردها (منبع رکوردهای این ماژول؛ فقط دسته‌های انتهایی؛ بدون انتخاب = رکوردی نشان داده نمی‌شود)" :options="$categoryOptions" :selected="old('categories', $categoryIds)" />
  @error('categories')<span class="adm-error">{{ $message }}</span>@enderror
  <label class="adm-field">حداکثر تعداد رکورد (خالی = همه)<input type="number" name="record_limit" min="1" max="1000" value="{{ old('record_limit', $module->record_limit) }}" dir="ltr">@error('record_limit')<span class="adm-error">{{ $message }}</span>@enderror</label>
  @foreach (['list' => 'نمای خانه (چیدمان در صفحه‌ها)', 'content' => 'نمای محتوا (صفحهٔ یک رکورد)', 'archive' => 'نمای آرشیو', 'print' => 'نمای چاپ'] as $kind => $label)
    @php($field = $kind === 'list' ? 'view_id' : $kind.'_view_id')
    <label class="adm-field">{{ $label }}
      <select name="{{ $field }}" @if ($kind === 'list') data-view-select @endif><option value="">پیش‌فرض</option>@foreach ($views->where('kind', $kind)->filter(fn ($v) => $v->module_type === null || $v->module_type === ($module->type_key ?? $v->module_type)) as $v)<option value="{{ $v->id }}" @selected((int) old($field, $module->{$field}) === $v->id)>{{ $v->title }}@if ($v->module_type) ({{ $v->module_type }})@endif</option>@endforeach</select>@error($field)<span class="adm-error">{{ $message }}</span>@enderror</label>
  @endforeach
  <fieldset class="adm-form">
    <legend>آرشیو</legend>
    <label><input type="checkbox" name="archive_enabled" value="1" @checked(old('archive_enabled', $module->archive_enabled))> آرشیو فعال (نشانی: <bdi dir="ltr">/زبان/صفحه/archive/{{ $module->exists ? $module->id : 'شناسهٔ ماژول' }}</bdi>؛ جای آن در قالب <bdi dir="ltr">[{ARCHIVE}]</bdi> است)</label>
    <label class="adm-field">شیوهٔ نمایش<select name="archive_mode"><option value="paged" @selected(old('archive_mode', $module->archive_mode) === 'paged')>صفحه‌بندی</option><option value="lazy" @selected(old('archive_mode', $module->archive_mode) === 'lazy')>بارگذاری تنبل (با اسکرول؛ بدون JS همان صفحه‌بندی)</option></select></label>
    <label class="adm-field">رکورد در هر صفحهٔ آرشیو<input type="number" name="archive_per_page" min="1" max="100" value="{{ old('archive_per_page', $module->archive_per_page) }}" dir="ltr">@error('archive_per_page')<span class="adm-error">{{ $message }}</span>@enderror</label>
  </fieldset>
  <label class="adm-field">ترتیب رکوردها
    <select name="order"><option value="">پیش‌فرض (ترتیب دستی)</option>@foreach ($orders as $o)<option value="{{ $o }}" @selected(old('order', $module->settings['order'] ?? '') === $o)>{{ ['position' => 'ترتیب دستی', 'date_desc' => 'تاریخ: جدیدترین اول', 'date_asc' => 'تاریخ: قدیمی‌ترین اول'][$o] }}</option>@endforeach</select></label>
  {{-- Extra settings the CHOSEN view asks for; the matching group is shown by JS when the view changes (all groups are in the page). --}}
  @foreach ($schemas as $s)
    <fieldset class="adm-form" data-view-fields="{{ $s->id }}" @if ((int) old('view_id', $module->view_id) !== $s->id) hidden @endif>
      <legend>تنظیمات این نما</legend>
      @foreach ($s->settings_schema as $f)
        @php($name = 'settings['.$f['key'].']')
        @php($value = old('settings.'.$f['key'], $module->settings[$f['key']] ?? ($f['default'] ?? '')))
        @if ($f['type'] === 'bool')
          <label><input type="checkbox" name="{{ $name }}" value="1" @checked($value)> {{ $f['label'] }}</label>
        @elseif ($f['type'] === 'select')
          <label class="adm-field">{{ $f['label'] }}<select name="{{ $name }}">@foreach ($f['options'] ?? [] as $opt)<option value="{{ $opt }}" @selected((string) $value === (string) $opt)>{{ $opt }}</option>@endforeach</select></label>
        @else
          <label class="adm-field">{{ $f['label'] }}<input name="{{ $name }}" type="{{ $f['type'] === 'number' ? 'number' : 'text' }}" step="any" value="{{ $value }}" maxlength="500"></label>
        @endif
        @error('settings.'.$f['key'])<span class="adm-error">{{ $message }}</span>@enderror
      @endforeach
    </fieldset>
  @endforeach
  <label class="adm-field">آیکن‌ها (هر خط یک آیکن: نام یا نشانی؛ <bdi dir="ltr">|off</bdi> یعنی پنهان)<textarea name="icons" class="adm-code" rows="3">{{ old('icons', $iconsText) }}</textarea>@error('icons')<span class="adm-error">{{ $message }}</span>@enderror</label>
  <div class="adm-actions"><button type="submit" class="adm-btn">ذخیره</button> <a href="{{ route('admin.modules') }}">بازگشت</a></div>
</form>
@if ($module->exists)
<details class="adm-card">
  <summary>حذف ماژول</summary>
  <form method="post" action="{{ route('admin.modules.destroy', $module) }}">@csrf @method('DELETE')<p>به زباله‌دان می‌رود و تا {{ config('cms.trash_days') }} روز قابل بازگردانی است.</p><button type="submit" class="adm-btn adm-btn-danger">حذف</button></form>
</details>
@endif
@endsection
