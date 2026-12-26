{{--
    Create / edit form of a page.

    Called by : App\Http\Controllers\Admin\PageAdminController::create() and edit()
    Posts to  : admin.pages.store (new) or admin.pages.update (existing)
    Extends   : admin.layout.  Data: page, locales, templates, parents (list of [Page, depth]), categoryOptions, categoryIds, keywords.
    Calls     : admin/partials/{toolbar,form-foot,siblings,revisions}; Tabs: [data-tabs] (admin.js).
    Notes     : a single select is used for every choice here (never a multiple select). The form never prints the
                page content as raw HTML; the textarea is escaped, and the model sanitises the content on save.
--}}
@extends('admin.layout')
@section('title', $page->exists ? 'ویرایش صفحه' : 'صفحهٔ جدید')
@section('aside')
@include('admin.partials.siblings', ['title' => 'صفحه‌ها', 'items' => $siblings, 'current' => $page->id, 'create' => route('admin.pages.create')])
@endsection
@section('content')
@include('admin.partials.toolbar', [
  'form' => 'page-form',
  'links' => $page->exists ? [[route('admin.pages.layout', $page), 'layout-template', 'مدیریت چیدمان'], ['/'.$page->language.($page->is_home ? '' : '/'.$page->slug), 'eye', 'مشاهدهٔ صفحه']] : [],
  'copyDialog' => $page->exists ? route('admin.pages.copy', $page) : null,
  'delete' => $page->exists ? [route('admin.pages.destroy', $page), 'صفحه به زباله‌دان می‌رود و تا '.config('cms.trash_days').' روز قابل بازگردانی است. ادامه می‌دهید؟'] : null,
])
<div class="adm-card" data-tabs>
<form method="post" id="page-form" action="{{ $page->exists ? route('admin.pages.update', $page) : route('admin.pages.store') }}" class="adm-form adm-form-wide">
  @csrf
  @if (session('template_ask'))
  @php($ask = session('template_ask'))
  <div class="adm-ask" role="alert">
    <input type="hidden" name="template_ok" value="1">
    @if ($ask['hidden'])<p>این قالب بخش‌های «{{ implode('، ', $ask['hidden']) }}» را ندارد؛ ماژول‌های آن‌ها «ناپیدا» می‌شوند (حذف نمی‌شوند).</p>@endif
    @if ($ask['modules'])<p>این قالب ماژول‌هایی برای بخش‌ها تعریف کرده است. با ماژول‌های این صفحه چه شود؟</p>@include('admin.partials.module-mode')@endif
    <p>بعد از انتخاب، دوباره «ذخیره» را بزنید.</p>
  </div>
  @endif
  @if ($page->exists)@method('PUT')@endif

  <div class="adm-form" data-tab="اطلاعات" data-tab-icon="file-text">
    <label class="adm-field">نام (شناسهٔ داخلی، اجباری)
      <input name="name" value="{{ old('name', $page->name) }}" required maxlength="160">
      @error('name')<span class="adm-error">{{ $message }}</span>@enderror
    </label>
    <label class="adm-field">عنوان (اختیاری؛ عنوان مرورگر و گوگل. خالی = نام)
      <input name="title" value="{{ old('title', $page->title) }}" maxlength="255">
      @error('title')<span class="adm-error">{{ $message }}</span>@enderror
    </label>
    <label class="adm-field">نشانی (slug؛ خالی = از عنوان، وگرنه از نام ساخته می‌شود)
      <input name="slug" value="{{ old('slug', $page->slug) }}" maxlength="160" dir="ltr">
      @error('slug')<span class="adm-error">{{ $message }}</span>@enderror
    </label>
    <label class="adm-field">زبان
      <select name="language" required>
        @foreach ($locales as $locale)<option value="{{ $locale->code }}" @selected(old('language', $page->language) === $locale->code)>{{ $locale->name }}</option>@endforeach
      </select>
      @error('language')<span class="adm-error">{{ $message }}</span>@enderror
    </label>
    <label class="adm-field">قالب
      <select name="template_id">
        <option value="">{{ $page->exists ? '— قالب خام (فقط محتوای صفحه) —' : 'قالب پیش‌فرض JSON هم‌نام صفحه (خودکار)' }}</option>
        @foreach ($templates as $template)<option value="{{ $template->id }}" @selected((int) old('template_id', $page->template_id) === $template->id)>{{ $template->title }}</option>@endforeach
      </select>
      @error('template_id')<span class="adm-error">{{ $message }}</span>@enderror
    </label>
    <label class="adm-field">وضعیت
      <select name="status" required>
        @foreach (['draft' => 'پیش‌نویس', 'published' => 'منتشرشده', 'scheduled' => 'زمان‌بندی‌شده', 'archived' => 'بایگانی'] as $value => $label)
          <option value="{{ $value }}" @selected(old('status', $page->status->value) === $value)>{{ $label }}</option>
        @endforeach
      </select>
      @error('status')<span class="adm-error">{{ $message }}</span>@enderror
    </label>
    <label class="adm-field">صفحهٔ مادر
      <select name="parent_id">
        <option value="">— سطح اول —</option>
        @foreach ($parents as [$parent, $depth])<option value="{{ $parent->id }}" @selected((int) old('parent_id', $page->parent_id) === $parent->id)>{{ str_repeat('— ', $depth) }}{{ $parent->title ?: $parent->name }}</option>@endforeach
      </select>
      @error('parent_id')<span class="adm-error">{{ $message }}</span>@enderror
    </label>
    <label class="adm-field">کلمات کلیدی (با ویرگول جدا کنید)
      <input name="keywords" value="{{ old('keywords', $keywords) }}" maxlength="1000">
    </label>
    <x-admin.picker name="categories" label="دسته‌بندی‌ها (فقط دسته‌های انتهایی)" :options="$categoryOptions" :selected="old('categories', $categoryIds)" />
    @error('categories')<span class="adm-error">{{ $message }}</span>@enderror
    @include('admin.partials.font-select', ['selected' => old('fonts', $page->fonts ?? [])])
    <label class="adm-check">
      <input type="checkbox" name="is_home" value="1" @checked(old('is_home', $page->is_home))> صفحهٔ اصلی این زبان
    </label>
  </div>

  <div class="adm-form" data-tab="محتوا" data-tab-icon="type">
    {{-- a div, not a <label>: a label hands every click inside the editor to the textarea and the selection is lost --}}
    <div class="adm-editor"><span>محتوا (اختیاری)</span>
      <textarea name="content" rows="14" data-richtext>{{ old('content', $page->content) }}</textarea>
      @error('content')<span class="adm-error">{{ $message }}</span>@enderror
    </div>
  </div>

  <div class="adm-form" data-tab="سربرگ و سئو" data-tab-icon="globe">
    <p>آیتم‌های سربرگ این صفحه: title، meta، canonical، alternate، JSON-LD (سوپرادمین: style و script هم). بر آیتم هم‌هویت قالب اولویت دارند.</p>
    <x-admin.head-items name="head_items" :rows="$headRows" :tags="$headTags" />
    @error('head_items')<span class="adm-error">{{ $message }}</span>@enderror
  </div>

  @include('admin.partials.form-foot')
</form>

@if ($page->exists)
<div data-tab="نسخه‌ها" data-tab-icon="history">
  @include('admin.partials.revisions', ['revisions' => $revisions, 'restoreRoute' => 'admin.pages.restore', 'item' => $page])
</div>
@endif
</div>
@endsection
