{{--
    Create / edit form of a page.

    Called by : App\Http\Controllers\Admin\PageAdminController::create() and edit()
    Posts to  : admin.pages.store (new) or admin.pages.update (existing)
    Extends   : admin.layout.  Data: page, locales, templates, parents (list of [Page, depth]).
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

  <label class="adm-field">عنوان
    <input name="title" value="{{ old('title', $page->title) }}" required maxlength="255">
    @error('title')<span class="adm-error">{{ $message }}</span>@enderror
  </label>
  <label class="adm-field">نام (شناسهٔ داخلی، اختیاری)
    <input name="name" value="{{ old('name', $page->name) }}" maxlength="160" dir="ltr">
    @error('name')<span class="adm-error">{{ $message }}</span>@enderror
  </label>
  <label class="adm-field">نشانی (slug؛ خالی = از عنوان ساخته می‌شود)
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
      <option value="">— بدون قالب —</option>
      @foreach ($templates as $template)<option value="{{ $template->id }}" @selected((int) old('template_id', $page->template_id) === $template->id)>{{ $template->title }}</option>@endforeach
    </select>
    @error('template_id')<span class="adm-error">{{ $message }}</span>@enderror
  </label>
  <label class="adm-field">وضعیت
    <select name="status" required>
      @foreach (['draft' => 'پیش‌نویس', 'published' => 'منتشرشده', 'scheduled' => 'زمان‌بندی‌شده', 'archived' => 'بایگانی', 'trash' => 'زباله‌دان'] as $value => $label)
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
  <label class="adm-field">محتوا (اختیاری)
    <textarea name="content" rows="8">{{ old('content', $page->content) }}</textarea>
    @error('content')<span class="adm-error">{{ $message }}</span>@enderror
  </label>
  <label class="adm-check">
    <input type="checkbox" name="is_home" value="1" @checked(old('is_home', $page->is_home))> صفحهٔ اصلی این زبان
  </label>

  <div class="adm-actions">
    <button type="submit" class="adm-btn">ذخیره</button>
    <a href="{{ route('admin.pages') }}">بازگشت به فهرست</a>
  </div>
</form>
@endsection
