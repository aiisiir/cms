{{--
    Layout screen of one page: its template's parts (in template order) with the modules placed in them.

    Called by : App\Http\Controllers\Admin\PageLayoutController::show()
    Extends   : admin.layout.  Data: page, variant (home|content|archive), independent, layout (App\Admin\PageLayout::build), modules (id, title, type_key for the add form), templates.
    Tabs      : the page's three layouts. Content and archive (the pages of its modules) use the home layout until made independent (a template of their own + a copy of the home placements).
    Posts to  : admin.pages.layout.store (add), .destroy (remove), .move (rescue a hidden module), .independent / .reset (content and archive tabs);
                drag & drop in public/admin/admin.js saves through admin.pages.layout.reorder (PUT).
    Looks     : a module of a part the template lost is "ناپیدا" (faded); a disabled module is "غیرفعال" (dashed, struck title).
    Shortcode : the button copies [{MODULE_id}] (data-copy, handled by admin.js); the id is also printed as text.
--}}
@extends('admin.layout')
@section('title', 'چیدمان: '.($page->title ?: $page->name))
@section('content')
@if (session('status'))<p class="adm-ok" role="status">{{ session('status') }}</p>@endif
@error('part_key')<p class="adm-error" role="alert">{{ $message }}</p>@enderror

<nav class="adm-tabs" aria-label="چیدمان‌های صفحه">
  <a href="{{ route('admin.pages.layout', $page) }}" @class(['is-current' => $variant === 'home'])>خانه (خود صفحه)</a>
  <a href="{{ route('admin.pages.layout.variant', [$page, 'content']) }}" @class(['is-current' => $variant === 'content'])>صفحهٔ محتوا</a>
  <a href="{{ route('admin.pages.layout.variant', [$page, 'archive']) }}" @class(['is-current' => $variant === 'archive'])>صفحهٔ آرشیو</a>
</nav>

@if (! $independent)
  <form method="post" action="{{ route('admin.pages.layout.independent', [$page, $variant]) }}" class="adm-card adm-form">
    @csrf
    <p>{{ $variant === 'content' ? 'صفحه‌های محتوای ماژول‌های این صفحه' : 'صفحه‌های آرشیو ماژول‌های این صفحه' }} اکنون عیناً از چیدمان «خانه» استفاده می‌کنند. برای چیدمان و قالب جدا، یک چیدمان مستقل بسازید؛ در آغاز کپی خانه است.</p>
    <label class="adm-field">قالب
      <select name="template_id" required>@foreach ($templates as $t)<option value="{{ $t->id }}" @selected($t->id === $page->template_id)>{{ $t->title }}</option>@endforeach</select>
    </label>
    <div class="adm-actions"><button type="submit" class="adm-btn">ساخت چیدمان مستقل</button></div>
  </form>
@else
@if ($variant !== 'home')
  <form method="post" action="{{ route('admin.pages.layout.reset', [$page, $variant]) }}" class="adm-card adm-form">@csrf @method('DELETE')
    <p>این چیدمان مستقل است. با بازگشت، ماژول‌ها دست نمی‌خورند ولی چیدمان جدا حذف می‌شود و دوباره چیدمان خانه به‌کار می‌رود.</p>
    <div class="adm-actions"><button type="submit" class="adm-btn adm-btn-danger">بازگشت به چیدمان خانه</button></div>
  </form>
@endif

@if ($layout['partKeys'] === [])
  <p class="adm-card">این صفحه قالب ندارد (قالب خام)، پس بخشی برای چیدن ماژول نیست. در ویرایش صفحه یک قالب انتخاب کنید.</p>
@endif

<div class="adm-parts" data-sortable-url="{{ route('admin.pages.layout.reorder', $page) }}?variant={{ $variant }}">
  @foreach ($layout['parts'] as $key => $items)
    <section class="adm-card adm-part">
      <h2 class="adm-part-title" dir="ltr">{{ $key }}</h2>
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
<form method="post" action="{{ route('admin.pages.layout.store', $page) }}" class="adm-card adm-form">
  @csrf
  <input type="hidden" name="variant" value="{{ $variant }}">
  <h2 class="adm-part-title">افزودن ماژول</h2>
  <label class="adm-field">ماژول
    <select name="module_id" required>
      @foreach ($modules as $module)<option value="{{ $module->id }}">{{ $module->title }} ({{ $module->type_key }}) #{{ $module->id }}</option>@endforeach
    </select>
  </label>
  <label class="adm-field">بخش
    <select name="part_key" required>@foreach ($layout['partKeys'] as $key)<option value="{{ $key }}">{{ $key }}</option>@endforeach</select>
  </label>
  <div class="adm-actions"><button type="submit" class="adm-btn">افزودن</button></div>
</form>
@endif
@endif
@endsection
