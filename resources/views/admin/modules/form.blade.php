{{--
    Create / edit a module.

    Called by : App\Http\Controllers\Admin\ModuleAdminController::create()/edit()
    Extends   : admin.layout.  Data: module, types, collections, views, schemas (views' settings_schema), orders, iconsText, categoryOptions, categoryIds, pages (where it is placed).
    Posts to  : admin.modules.store / .update / .destroy.  Calls: components/admin/picker (categories); copy button and [data-view-select] in public/admin/admin.js.
--}}
@extends('admin.layout')
@section('title', $module->exists ? 'ویرایش ماژول #'.$module->id : 'ماژول جدید')
@section('content')
@if (session('status'))<p class="adm-ok" role="status">{{ session('status') }}</p>@endif
@if ($module->exists)
<p>کد جاسازی در محتوا: <code dir="ltr">[{MODULE_{{ $module->id }}}]</code> <button type="button" class="adm-btn adm-btn-quiet" data-copy="[{MODULE_{{ $module->id }}}]">کپی</button></p>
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
  <label class="adm-field">مجموعهٔ رکوردها
    <select name="collection_id"><option value="">—</option>@foreach ($collections as $c)<option value="{{ $c->id }}" @selected((int) old('collection_id', $module->collection_id) === $c->id)>{{ $c->title }}</option>@endforeach</select>@error('collection_id')<span class="adm-error">{{ $message }}</span>@enderror</label>
  <x-admin.picker name="categories" label="فیلتر دسته‌بندی (هیچ‌کدام = همهٔ رکوردها؛ فقط دسته‌های انتهایی)" :options="$categoryOptions" :selected="old('categories', $categoryIds)" />
  @error('categories')<span class="adm-error">{{ $message }}</span>@enderror
  <label class="adm-field">حداکثر تعداد رکورد (خالی = همه)<input type="number" name="record_limit" min="1" max="1000" value="{{ old('record_limit', $module->record_limit) }}" dir="ltr">@error('record_limit')<span class="adm-error">{{ $message }}</span>@enderror</label>
  <label class="adm-field">نما
    <select name="view_id" data-view-select><option value="">پیش‌فرض نوع ماژول</option>@foreach ($views as $v)<option value="{{ $v->id }}" @selected((int) old('view_id', $module->view_id) === $v->id)>{{ $v->title }}@if ($v->module_type) ({{ $v->module_type }})@endif</option>@endforeach</select></label>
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
