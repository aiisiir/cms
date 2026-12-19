{{--
    Layout screen of one page: its template's parts (in template order) with the modules placed in them.

    Called by : App\Http\Controllers\Admin\PageLayoutController::show()
    Extends   : admin.layout.  Data: page, layout (App\Admin\PageLayout::build), modules (existing, for "insert an existing module"),
                types (ModuleRegistry), views, templates (+ impact: template id => parts that would become "ناپیدا"), categoryOptions.
    Posts to  : admin.pages.layout.store (new module of a type / existing module into a part), .template, .destroy, .move, .duplicate,
                admin.modules.quick (gear popup, categories popup, on/off). Every form here is data-ajax: public/admin/layout.js sends it
                with fetch and swaps the page content, so nothing reloads or jumps.
    Drag & drop (layout.js): cards inside/between parts -> admin.pages.layout.reorder (PUT); a type from the palette into a part creates a module there.
--}}
@extends('admin.layout')
@section('title', 'مدیریت چیدمان: '.($page->title ?: $page->name))
@push('scripts')<script src="/admin/layout.js" defer></script>@endpush
@can('modules.manage')
@section('aside')
<h2 class="adm-part-title">ماژول‌ها</h2>
<p class="adm-hint">یک نوع را به یکی از بخش‌ها بکشید تا ماژول تازه همان‌جا ساخته شود.</p>
<ul class="adm-palette">
  @foreach ($types as $type)
    <li class="adm-palette-item" draggable="true" data-palette-type="{{ $type->key }}"><x-admin.icon :name="$type->icon" />{{ $type->label }}</li>
  @endforeach
</ul>
@endsection
@endcan
@section('content')
<div class="adm-toolbar">
  <a class="adm-btn-ghost" href="{{ route('admin.pages.edit', $page) }}"><x-admin.icon name="pencil" />ویرایش صفحه</a>
  <span class="adm-toolbar-end adm-hint">قالب: <strong>{{ $page->template?->title ?? 'بدون قالب' }}</strong></span>
  <button type="button" class="adm-btn-ghost" data-dialog-open="adm-templates"><x-admin.icon name="layout-template" />تغییر قالب</button>
  @if ($page->template)@can('templates.manage')<a class="adm-btn-ghost" href="{{ route('admin.templates.edit', $page->template) }}"><x-admin.icon name="pencil" />ویرایش قالب</a>@endcan @endif
</div>

@if ($layout['partKeys'] === [])
  <p class="adm-card">این صفحه قالب ندارد (قالب خام)، پس بخشی برای چیدن ماژول نیست. «تغییر قالب» را بزنید.</p>
@endif

<div class="adm-parts" data-sortable-url="{{ route('admin.pages.layout.reorder', $page) }}">
  @foreach ($layout['parts'] as $key => $items)
    <section class="adm-card adm-part">
      <div class="adm-part-head">
        <h2 class="adm-part-title" dir="ltr">{{ $key }}</h2>
        <span class="adm-part-add">
          @can('modules.manage')<button type="button" class="adm-btn-ghost" data-add-part="{{ $key }}" data-add-mode="new"><x-admin.icon name="plus" />ماژول جدید</button>@endcan
          <button type="button" class="adm-btn-ghost" data-add-part="{{ $key }}" data-add-mode="existing"><x-admin.icon name="import" />افزودن ماژول موجود</button>
        </span>
      </div>
      <ul class="adm-slots" data-sortable data-part="{{ $key }}">
        @foreach ($items as $item)@include('admin.pages.partials.placement', ['item' => $item, 'page' => $page, 'hidden' => false])@endforeach
      </ul>
    </section>
  @endforeach
</div>

@if ($layout['hidden'] !== [])
  <section class="adm-card adm-hidden-block">
    <h2 class="adm-part-title">ناپیدا: بخش‌هایی که دیگر در قالب نیستند</h2>
    <p>این ماژول‌ها در صفحه نمایش داده نمی‌شوند ولی حذف نشده‌اند. به یکی از بخش‌های موجود منتقل کنید یا از این صفحه بردارید.</p>
    <ul class="adm-slots">
      @foreach ($layout['hidden'] as $item)@include('admin.pages.partials.placement', ['item' => $item, 'page' => $page, 'hidden' => true, 'partKeys' => $layout['partKeys']])@endforeach
    </ul>
  </section>
@endif

<dialog class="adm-dialog" id="adm-templates" aria-labelledby="adm-templates-title">
  <div class="adm-dialog-box">
    <h2 class="adm-part-title" id="adm-templates-title">قالب این صفحه</h2>
    <ul class="adm-template-list">
      @foreach ($templates as $t)
        <li>
          <span>{{ $t->title }} @if ($t->id === $page->template_id)<span class="adm-badge">قالب فعلی</span>@endif</span>
          <span class="adm-hint" dir="ltr">{{ implode(' · ', $t->parts ?? []) }}</span>
          @if ($t->id !== $page->template_id)
          <form method="post" action="{{ route('admin.pages.layout.template', $page) }}" data-ajax>
            @csrf @method('PUT') <input type="hidden" name="template_id" value="{{ $t->id }}">
            @if (\App\Support\TemplateLayout::modules($t->layout ?? []))<select name="module_mode" aria-label="ماژول‌های قالب"><option value="keep">ماژول‌های موجود حفظ و جدیدها اضافه شوند</option><option value="rebuild">ماژول‌ها حذف و از نو ساخته شوند</option><option value="none">هیچ تغییری در ماژول‌ها ایجاد نشود</option></select>@endif
            <button type="submit" class="adm-btn-ghost" @if ($impact[$t->id]) data-confirm="این قالب بخش‌های «{{ implode('، ', $impact[$t->id]) }}» را ندارد؛ ماژول‌های آن‌ها «ناپیدا» می‌شوند (حذف نمی‌شوند و با انتقال به بخش دیگر برمی‌گردند). قالب اعمال شود؟" @endif>اعمال به این صفحه</button>
          </form>
          @endif
        </li>
      @endforeach
    </ul>
    <div class="adm-actions"><button type="button" class="adm-btn adm-btn-quiet" data-dialog-close>بستن</button></div>
  </div>
</dialog>

@if ($layout['partKeys'] !== [])
<dialog class="adm-dialog" id="adm-add" aria-labelledby="adm-add-title">
  <div class="adm-dialog-box">
    <h2 class="adm-part-title" id="adm-add-title">افزودن ماژول به بخش <bdi dir="ltr" data-add-part-name></bdi></h2>
    @can('modules.manage')
    <form method="post" action="{{ route('admin.pages.layout.store', $page) }}" class="adm-add-types" data-ajax data-mode="new">
      @csrf <input type="hidden" name="part_key">
      @foreach ($types as $type)<button type="submit" name="type_key" value="{{ $type->key }}" class="adm-btn-ghost"><x-admin.icon :name="$type->icon" />{{ $type->label }}</button>@endforeach
    </form>
    @endcan
    <form method="post" action="{{ route('admin.pages.layout.store', $page) }}" class="adm-form" data-ajax data-mode="existing">
      @csrf <input type="hidden" name="part_key">
      <label class="adm-field">ماژول موجود (همان ماژول، نه نسخهٔ جدید؛ تغییرش در همهٔ صفحه‌های دارای آن دیده می‌شود)
        <select name="module_id" required>@foreach ($modules as $module)<option value="{{ $module->id }}">{{ $module->title }} · {{ $module->type_key }} · #{{ $module->id }}</option>@endforeach</select>
      </label>
      <div class="adm-actions"><button type="submit" class="adm-btn">افزودن</button></div>
    </form>
    <div class="adm-actions"><button type="button" class="adm-btn adm-btn-quiet" data-dialog-close>بستن</button></div>
  </div>
</dialog>
<form method="post" action="{{ route('admin.pages.layout.store', $page) }}" data-drop-form hidden>@csrf <input name="part_key"><input name="type_key"></form>
@endif
@endsection
