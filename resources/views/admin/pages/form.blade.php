{{--
    Create / edit form of a page.

    Called by : App\Http\Controllers\Admin\PageAdminController::create() and edit()
    Posts to  : admin.pages.store (new) or admin.pages.update (existing)
    Extends   : admin.layout.  Data: page, locales, templates, parents (list of [Page, depth]), categoryOptions, categoryIds, keywords.
    Calls     : admin/partials/revisions; components/admin/picker (searchable multiple choice).
    Notes     : a single select is used for every choice here (never a multiple select). The form never prints the
                page content as raw HTML; the textarea is escaped, and the model sanitises the content on save.
--}}
@extends('admin.layout')
@section('title', $page->exists ? 'ویرایش صفحه' : 'صفحهٔ جدید')
@section('content')
@if (session('status'))<p class="adm-ok" role="status">{{ session('status') }}</p>@endif
<form method="post" action="{{ $page->exists ? route('admin.pages.update', $page) : route('admin.pages.store') }}" class="adm-card adm-form">
  @csrf
  @if ($page->exists)@method('PUT')@endif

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
      <option value="">— قالب خام (فقط محتوای صفحه) —</option>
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
      @foreach ($parents as [$parent, $depth])<option value="{{ $parent->id }}" @selected((int) old('parent_id', $page->parent_id) === $parent->id)>{{ str_repeat('— ', $depth) }}{{ $parent->title }}</option>@endforeach
    </select>
    @error('parent_id')<span class="adm-error">{{ $message }}</span>@enderror
  </label>
  <x-admin.picker name="categories" label="دسته‌بندی‌ها (فقط دسته‌های انتهایی)" :options="$categoryOptions" :selected="old('categories', $categoryIds)" />
  @error('categories')<span class="adm-error">{{ $message }}</span>@enderror
  <label class="adm-field">کلمات کلیدی (با ویرگول جدا کنید)
    <input name="keywords" value="{{ old('keywords', $keywords) }}" maxlength="1000">
  </label>
  <label class="adm-field">محتوا (اختیاری)
    <textarea name="content" rows="8" data-richtext>{{ old('content', $page->content) }}</textarea>
    @error('content')<span class="adm-error">{{ $message }}</span>@enderror
  </label>
  <details class="adm-card" @open($errors->has('head_items') || $page->head_items)>
    <summary>آیتم‌های سربرگ این صفحه (سئو: title، meta، canonical، alternate، JSON-LD؛ سوپرادمین: style و script هم؛ بر آیتم هم‌هویت قالب اولویت دارند)</summary>
    <x-admin.head-items name="head_items" :rows="$headRows" :tags="$headTags" />
    @error('head_items')<span class="adm-error">{{ $message }}</span>@enderror
  </details>
  <label class="adm-check">
    <input type="checkbox" name="is_home" value="1" @checked(old('is_home', $page->is_home))> صفحهٔ اصلی این زبان
  </label>

  @if ($page->exists)<p><a href="{{ route('admin.pages.preview', $page) }}" target="_blank">پیش‌نمایش صفحه (با هر وضعیتی)</a></p>@endif
  <div class="adm-actions">
    <button type="submit" class="adm-btn">ذخیره</button>
    @if ($page->exists)<a href="{{ route('admin.pages.layout', $page) }}">چیدمان ماژول‌ها</a>@endif
    <a href="{{ route('admin.pages') }}">بازگشت به فهرست</a>
  </div>
</form>

@if ($page->exists)
<details class="adm-card">
  <summary>حذف صفحه</summary>
  @error('delete')<p class="adm-error" role="alert">{{ $message }}</p>@enderror
  <form method="post" action="{{ route('admin.pages.destroy', $page) }}">@csrf @method('DELETE')<p>صفحه به زباله‌دان می‌رود و تا {{ config('cms.trash_days') }} روز قابل بازگردانی است.</p><button type="submit" class="adm-btn adm-btn-danger">حذف</button></form>
</details>
@include('admin.partials.revisions', ['revisions' => $revisions, 'restoreRoute' => 'admin.pages.restore', 'item' => $page])
@endif
@endsection
