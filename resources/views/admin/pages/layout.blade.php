{{--
    Layout screen of one page: its template's parts (in template order) with the modules placed in them.

    Called by : App\Http\Controllers\Admin\PageLayoutController::show()
    Extends   : admin.layout.  Data: page, layout (App\Admin\PageLayout::build), modules (existing, for "use an existing module"),
                types (ModuleRegistry), views, templates.
    Posts to  : admin.pages.layout.store (a new module of a type, or an existing one, into a part), .template (page template),
                .destroy (take off this page), .move (rescue a hidden module), admin.modules.quick (gear popup, on/off).
    Drag & drop (public/admin/admin.js): placements inside/between parts -> admin.pages.layout.reorder (PUT);
                a type from the palette into a part -> the hidden [data-drop-form] (creates the module there).
    Looks     : cards with the type's icon in a corner; "ناپیدا" = faded (the template lost the part); "غیرفعال" = dashed, struck title.
    Shortcode : the copy button copies [{MODULE_id}] (data-copy).
--}}
@extends('admin.layout')
@section('title', 'مدیریت چیدمان: '.($page->title ?: $page->name))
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
  <a class="adm-btn-ghost" href="{{ route('admin.pages') }}"><x-admin.icon name="list" />بازگشت به فهرست</a>
  <form method="post" action="{{ route('admin.pages.layout.template', $page) }}" class="adm-inline adm-toolbar-end">
    @csrf @method('PUT')
    <select name="template_id" aria-label="قالب صفحه"><option value="">بدون قالب (خام)</option>@foreach ($templates as $t)<option value="{{ $t->id }}" @selected($page->template_id === $t->id)>{{ $t->title }}</option>@endforeach</select>
    <button type="submit" class="adm-btn-ghost"><x-admin.icon name="layout-template" />تغییر قالب</button>
  </form>
</div>
@error('part_key')<p class="adm-error" role="alert">{{ $message }}</p>@enderror
@error('type_key')<p class="adm-error" role="alert">{{ $message }}</p>@enderror

@if ($layout['partKeys'] === [])
  <p class="adm-card">این صفحه قالب ندارد (قالب خام)، پس بخشی برای چیدن ماژول نیست. از بالا یک قالب انتخاب کنید.</p>
@endif

<div class="adm-parts" data-sortable-url="{{ route('admin.pages.layout.reorder', $page) }}">
  @foreach ($layout['parts'] as $key => $items)
    <section class="adm-card adm-part">
      <div class="adm-part-head">
        <h2 class="adm-part-title" dir="ltr">{{ $key }}</h2>
        <button type="button" class="adm-iconbtn" data-add-part="{{ $key }}" title="افزودن ماژول به این بخش" aria-label="افزودن ماژول به بخش {{ $key }}"><x-admin.icon name="plus" /></button>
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

@if ($layout['partKeys'] !== [])
<form method="post" action="{{ route('admin.pages.layout.store', $page) }}" data-drop-form hidden>@csrf <input name="part_key"><input name="type_key"></form>
<dialog class="adm-dialog" id="adm-add" aria-labelledby="adm-add-title">
  <div class="adm-dialog-box">
    <h2 class="adm-part-title" id="adm-add-title">افزودن ماژول به بخش <bdi dir="ltr" data-add-part-name></bdi></h2>
    @can('modules.manage')
    <form method="post" action="{{ route('admin.pages.layout.store', $page) }}" class="adm-add-types">
      @csrf <input type="hidden" name="part_key">
      @foreach ($types as $type)<button type="submit" name="type_key" value="{{ $type->key }}" class="adm-btn-ghost"><x-admin.icon :name="$type->icon" />{{ $type->label }} (جدید)</button>@endforeach
    </form>
    @endcan
    <form method="post" action="{{ route('admin.pages.layout.store', $page) }}" class="adm-form">
      @csrf <input type="hidden" name="part_key">
      <label class="adm-field">یا یک ماژول موجود
        <select name="module_id" required>@foreach ($modules as $module)<option value="{{ $module->id }}">{{ $module->title }} ({{ $module->type_key }}) #{{ $module->id }}</option>@endforeach</select>
      </label>
      <div class="adm-actions"><button type="submit" class="adm-btn">افزودن</button><button type="button" class="adm-btn adm-btn-quiet" data-dialog-close>انصراف</button></div>
    </form>
  </div>
</dialog>
@endif
@endsection
