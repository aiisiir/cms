{{--
    Create / edit a module.

    Called by : App\Http\Controllers\Admin\ModuleAdminController::create()/edit()
    Extends   : admin.layout.  Data: module, types, views, schemas (views' settings_schema), orders, iconsText, categoryOptions, categoryIds, pageTree + placedIds (where it is placed).
    Posts to  : admin.modules.store / .update / .destroy.  Calls: admin/partials/{toolbar,form-foot,siblings}; components/admin/picker (categories); copy button and [data-view-select] in public/admin/admin.js.
--}}
@extends('admin.layout')
@section('title', $module->exists ? 'ویرایش ماژول #'.$module->id : 'ماژول جدید')
@section('aside')
@include('admin.partials.siblings', ['title' => 'ماژول‌ها', 'items' => $siblings, 'current' => $module->id, 'create' => route('admin.modules.create')])
@endsection
@section('content')
@include('admin.partials.toolbar', [
  'form' => 'module-form', 'back' => route('admin.modules'),
  'links' => $module->exists ? [[route('admin.records', $module->type_key), 'list', 'رکوردهای این ماژول']] : [],
  'duplicate' => $module->exists ? route('admin.modules.duplicate', $module) : null,
  'delete' => $module->exists ? [route('admin.modules.destroy', $module), 'ماژول به زباله‌دان می‌رود و تا '.config('cms.trash_days').' روز قابل بازگردانی است. ادامه می‌دهید؟'] : null,
])
@if ($module->exists)
<p>کد جاسازی در محتوا: <code dir="ltr">[{MODULE_{{ $module->id }}}]</code> <button type="button" class="adm-btn-ghost" data-copy="[{MODULE_{{ $module->id }}}]"><x-admin.icon name="copy" />کپی</button></p>
@endif
<div class="adm-card" data-tabs>
<form method="post" id="module-form" action="{{ $module->exists ? route('admin.modules.update', $module) : route('admin.modules.store') }}" class="adm-form adm-form-wide">
  @csrf @if ($module->exists) @method('PUT') @endif
  <div class="adm-form" data-tab="اطلاعات" data-tab-icon="package">
    @if ($module->exists)
      <p>نوع: <bdi dir="ltr">{{ $module->type_key }}</bdi></p>
    @else
      <label class="adm-field">نوع<select name="type_key" required>@foreach ($types as $t)<option value="{{ $t }}" @selected(old('type_key') === $t)>{{ $t }}</option>@endforeach</select>@error('type_key')<span class="adm-error">{{ $message }}</span>@enderror</label>
    @endif
    <label class="adm-field">عنوان (اختیاری)<input name="title" value="{{ old('title', $module->title) }}" maxlength="255"></label>
    <label class="adm-check"><input type="checkbox" name="show_title" value="1" @checked(old('show_title', $module->show_title))> نمایش عنوان</label>
    <label class="adm-check"><input type="checkbox" name="is_enabled" value="1" @checked(old('is_enabled', $module->is_enabled))> فعال</label>
    <label class="adm-check"><input type="checkbox" name="show_date" value="1" @checked(old('show_date', $module->show_date))> نمایش تاریخ رکوردها</label>
    <label class="adm-field">حداکثر تعداد رکورد (خالی = همه)<input type="number" name="record_limit" min="1" max="1000" value="{{ old('record_limit', $module->record_limit) }}" dir="ltr">@error('record_limit')<span class="adm-error">{{ $message }}</span>@enderror</label>
  </div>
  <div class="adm-form" data-tab="نما و نمایش" data-tab-icon="eye">
    <label class="adm-field">نما
      <select name="view_id" data-view-select><option value="">پیش‌فرض نوع ماژول</option>@foreach ($views as $v)<option value="{{ $v->id }}" @selected((int) old('view_id', $module->view_id) === $v->id)>{{ $v->title }}@if ($v->module_type) ({{ $v->module_type }})@endif</option>@endforeach</select></label>
    @can ('views.manage')
    <div class="adm-actions"><button type="button" class="adm-btn-ghost" data-embed="view" data-embed-select="[data-view-select]" data-embed-url="{{ route('admin.views.create', ['embed' => 1]) }}" title="درج سریع نما"><x-admin.icon name="plus" />نمای جدید</button>
    <button type="button" class="adm-btn-ghost" data-embed="view" data-embed-select="[data-view-select]" data-embed-url="/admin/views/{id}/edit?embed=1" title="ویرایش سریع نمای انتخاب‌شده"><x-admin.icon name="pencil" />ویرایش این نما</button></div>
    @endcan
    <label class="adm-field">ترتیب رکوردها
      <select name="order"><option value="">پیش‌فرض (ترتیب دستی)</option>@foreach ($orders as $o)<option value="{{ $o }}" @selected(old('order', $module->settings['order'] ?? '') === $o)>{{ ['position' => 'ترتیب دستی', 'date_desc' => 'تاریخ: جدیدترین اول', 'date_asc' => 'تاریخ: قدیمی‌ترین اول'][$o] }}</option>@endforeach</select></label>
    <input type="hidden" name="inspect" value="0"><label class="adm-check"><input type="checkbox" name="inspect" value="1" @checked(old('inspect', $module->exists ? ($module->settings['inspect'] ?? false) : true))> نمای سیستمی «مشاهده پارامترها»: به‌جای نما، همهٔ متغیرهای قابل‌استفاده و ساختار JSON با اولین رکورد واقعی را نشان می‌دهد (برای نوشتن نمای خودتان؛ بعدش خاموشش کنید)</label>
    <input type="hidden" name="attachments" value="0"><label class="adm-check"><input type="checkbox" name="attachments" value="1" @checked(old('attachments', $module->settings['attachments'] ?? true))> نمایش پیوست‌ها (تصویر و فایل رکوردها) در نما — خاموش = پیوست‌ها اصلاً کوئری نمی‌شوند و صفحه سریع‌تر است</label>
    {{-- Extra settings the CHOSEN view asks for; the matching group is shown by JS when the view changes (all groups are in the page). --}}
    @foreach ($schemas as $s)
      <fieldset class="adm-form adm-fieldset-plain" data-view-fields="{{ $s->id }}" @if ((int) old('view_id', $module->view_id) !== $s->id) hidden @endif>
        <legend>تنظیمات این نما</legend>
        @foreach ($s->settings_schema as $f)
          @php($name = 'settings['.$f['key'].']')
          @php($value = old('settings.'.$f['key'], $module->settings[$f['key']] ?? ($f['default'] ?? '')))
          @if ($f['type'] === 'bool')
            <label class="adm-check"><input type="checkbox" name="{{ $name }}" value="1" @checked($value)> {{ $f['label'] }}</label>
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
  </div>
  <div class="adm-form" data-tab="دسته‌بندی‌ها" data-tab-icon="tag">
    <x-admin.picker name="categories" label="فیلتر دسته‌بندی (هیچ‌کدام = همهٔ رکوردهای همین نوع به زبان صفحه؛ فقط دسته‌های انتهایی)" :options="$categoryOptions" :selected="old('categories', $categoryIds)" />
    @error('categories')<span class="adm-error">{{ $message }}</span>@enderror
  </div>
  @if ($module->exists)
  <div class="adm-form" data-tab="صفحه‌ها" data-tab-icon="file-text">
    @if ($pageTree->isEmpty())<p>این ماژول هنوز در هیچ صفحه‌ای نیست. از «مدیریت چیدمان» هر صفحه اضافه‌اش کنید.</p>
    @else @include('admin.modules.page-node', ['pages' => $pageTree->get(0, collect()), 'byParent' => $pageTree])@endif
  </div>
  @endif
  @include('admin.partials.form-foot', ['back' => route('admin.modules')])
</form>
</div>
@endsection
