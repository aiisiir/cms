{{--
    Create / edit form of a record.

    Called by : App\Http\Controllers\Admin\RecordAdminController::create() and edit()
    Posts to  : admin.records.store (new) or admin.records.update (existing); delete goes to admin.records.destroy.
    Extends   : admin.layout.  Data: collection, record, locales, categoryOptions, categoryIds, mediaOptions, attachmentIds, featuredId, keywords, headRows, headTags, recordDate, publishAt, revisions.
    Calls     : admin/partials/revisions; components/admin/picker (categories).  The textareas are escaped; the model sanitises content on save.
--}}
@extends('admin.layout')
@section('title', $record->exists ? 'ویرایش رکورد' : 'رکورد جدید در '.$collection->title)
@section('content')
@if (session('status'))<p class="adm-ok" role="status">{{ session('status') }}</p>@endif
<form method="post" action="{{ $record->exists ? route('admin.records.update', $record) : route('admin.records.store', $collection) }}" class="adm-card adm-form">
  @csrf
  @if ($record->exists)@method('PUT')@endif

  <label class="adm-field">نام (شناسهٔ داخلی، اجباری)
    <input name="name" value="{{ old('name', $record->name) }}" required maxlength="160">
    @error('name')<span class="adm-error">{{ $message }}</span>@enderror
  </label>
  <label class="adm-field">عنوان (اختیاری؛ نما تصمیم می‌گیرد نشان بدهد یا نه)
    <input name="title" value="{{ old('title', $record->title) }}" maxlength="255">
    @error('title')<span class="adm-error">{{ $message }}</span>@enderror
  </label>
  <label class="adm-field">نشانی صفحهٔ محتوا (slug؛ خالی = ساخته می‌شود: از عنوان، وگرنه نام)
    <input name="slug" value="{{ old('slug', $record->slug) }}" maxlength="160" dir="ltr">
    @error('slug')<span class="adm-error">{{ $message }}</span>@enderror
  </label>
  <label class="adm-field">زبان
    <select name="language" required>@foreach ($locales as $locale)<option value="{{ $locale->code }}" @selected(old('language', $record->language) === $locale->code)>{{ $locale->name }}</option>@endforeach</select>
    @error('language')<span class="adm-error">{{ $message }}</span>@enderror
  </label>
  <label class="adm-field">خلاصه
    <textarea name="summary" rows="3">{{ old('summary', $record->summary) }}</textarea>
    @error('summary')<span class="adm-error">{{ $message }}</span>@enderror
  </label>
  <label class="adm-field">محتوا
    <textarea name="content" rows="8" data-richtext>{{ old('content', $record->content) }}</textarea>
  </label>
  <label class="adm-field">با کلیک کجا برود؟
    <select name="link_mode">
      <option value="detail" @selected(old('link_mode', $record->link_mode) === 'detail')>صفحهٔ محتوای خودش</option>
      <option value="external" @selected(old('link_mode', $record->link_mode) === 'external')>منبع خارجی (نشانی زیر)</option>
    </select>
  </label>
  <label class="adm-field">منبع خارجی (آدرس، tel:، mailto:)
    <input name="url" value="{{ old('url', $record->url) }}" maxlength="2048" dir="ltr">
    @error('url')<span class="adm-error">{{ $message }}</span>@enderror
  </label>
  <label class="adm-field">آیکن (نام یا کلاس)
    <input name="icon" value="{{ old('icon', $record->icon) }}" maxlength="100" dir="ltr">
  </label>
  <label class="adm-field">تاریخ (به وقت {{ config('cms.display_timezone') }})
    <input type="datetime-local" name="record_date" value="{{ old('record_date', $recordDate) }}" dir="ltr">
    @error('record_date')<span class="adm-error">{{ $message }}</span>@enderror
  </label>
  <label class="adm-field">وضعیت
    <select name="status" required>
      @foreach (['draft' => 'پیش‌نویس', 'published' => 'منتشرشده', 'scheduled' => 'زمان‌بندی‌شده', 'archived' => 'بایگانی'] as $value => $label)
        <option value="{{ $value }}" @selected(old('status', $record->status->value) === $value)>{{ $label }}</option>
      @endforeach
    </select>
  </label>
  <label class="adm-field">زمان انتشار (برای «زمان‌بندی‌شده»)
    <input type="datetime-local" name="publish_at" value="{{ old('publish_at', $publishAt) }}" dir="ltr">
    @error('publish_at')<span class="adm-error">{{ $message }}</span>@enderror
  </label>
  <x-admin.picker name="categories" label="دسته‌بندی‌ها (فقط دسته‌های انتهایی)" :options="$categoryOptions" :selected="old('categories', $categoryIds)" />
  @error('categories')<span class="adm-error">{{ $message }}</span>@enderror
  <x-admin.picker name="attachments" label="پیوست‌ها (تصویر، سند، ویدیو، صوت)" :options="$mediaOptions" :selected="old('attachments', $attachmentIds)" />
  <label class="adm-field">تصویر شاخص (یکی از تصویرهای پیوست‌شده؛ خودکار انتخاب نمی‌شود)
    <select name="featured_id">
      <option value="">— بدون تصویر شاخص —</option>
      @foreach ($mediaOptions as $option)@if ($option['image'])<option value="{{ $option['id'] }}" @selected((int) old('featured_id', $featuredId) === $option['id'])>{{ $option['label'] }}</option>@endif @endforeach
    </select>
    @error('featured_id')<span class="adm-error">{{ $message }}</span>@enderror
  </label>
  <label class="adm-field">کلمات کلیدی (با ویرگول جدا کنید)
    <input name="keywords" value="{{ old('keywords', $keywords) }}" maxlength="1000">
  </label>

  <details class="adm-card" @open($errors->has('head_items') || $record->head_items)>
    <summary>آیتم‌های سربرگ این رکورد (سئو: title، meta، canonical، alternate، JSON-LD؛ سوپرادمین: style و script هم؛ بر آیتم هم‌هویت صفحه و قالب اولویت دارند)</summary>
    <x-admin.head-items name="head_items" :rows="$headRows" :tags="$headTags" />
    @error('head_items')<span class="adm-error">{{ $message }}</span>@enderror
  </details>

  <div class="adm-actions">
    <button type="submit" class="adm-btn">ذخیره</button>
    <a href="{{ route('admin.records', $collection) }}">بازگشت</a>
  </div>
</form>

@if ($record->exists)
@include('admin.partials.revisions', ['revisions' => $revisions, 'restoreRoute' => 'admin.records.restore', 'item' => $record])
<details class="adm-card">
  <summary>حذف رکورد</summary>
  <form method="post" action="{{ route('admin.records.destroy', $record) }}">
    @csrf @method('DELETE')
    <p>رکورد به زباله‌دان می‌رود و تا {{ config('cms.trash_days') }} روز قابل بازگردانی است؛ بعد از آن با تاریخچه‌اش برای همیشه پاک می‌شود.</p>
    <button type="submit" class="adm-btn adm-btn-danger">بله، حذف شود</button>
  </form>
</details>
@endif
@endsection
