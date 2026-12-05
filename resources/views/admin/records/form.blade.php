{{--
    Create / edit form of a record (tabs: info, content, categories, media, versions). A link record has no content page: only its address.

    Called by : App\Http\Controllers\Admin\RecordAdminController::create() and edit()
    Posts to  : admin.records.store (new) or admin.records.update (existing); delete goes to admin.records.destroy (button in the toolbar).
    Extends   : admin.layout.  Data: type, label, record, locales, categoryOptions, categoryIds, attached, featuredId, keywords, recordDate, publishAt, revisions, siblings.
    Calls     : admin/partials/{toolbar,form-foot,siblings,revisions}; components/admin/{picker,attachments}.  The textareas are escaped; the model sanitises content on save.
--}}
@extends('admin.layout')
@php($isLink = $type === 'link')
@section('title', $record->exists ? 'ویرایش: '.$label : 'رکورد جدید: '.$label)
@section('aside')
@include('admin.partials.siblings', ['title' => $label, 'items' => $siblings, 'current' => $record->id, 'create' => route('admin.records.create', $type)])
@endsection
@section('content')
@if (session('created'))<p><a class="adm-btn-ghost" href="{{ session('created') }}"><x-admin.icon name="pencil" />ویرایش رکوردِ تازه ساخته‌شده</a></p>@endif
@include('admin.partials.toolbar', [
  'form' => 'record-form', 'back' => route('admin.records', $type),
  'delete' => $record->exists ? [route('admin.records.destroy', $record), 'رکورد به زباله‌دان می‌رود و تا '.config('cms.trash_days').' روز قابل بازگردانی است؛ بعد از آن با تاریخچه‌اش برای همیشه پاک می‌شود. ادامه می‌دهید؟'] : null,
])
<div class="adm-card" data-tabs>
<form method="post" id="record-form" action="{{ $record->exists ? route('admin.records.update', $record) : route('admin.records.store', $type) }}" class="adm-form adm-form-wide">
  @csrf
  @if ($record->exists)@method('PUT')@endif

  <div class="adm-form" data-tab="اطلاعات" data-tab-icon="file-text">
    <label class="adm-field">نام (شناسهٔ داخلی، اجباری)
      <input name="name" value="{{ old('name', $record->name) }}" required maxlength="160">
      @error('name')<span class="adm-error">{{ $message }}</span>@enderror
    </label>
    <label class="adm-field">عنوان (اختیاری؛ نما تصمیم می‌گیرد نشان بدهد یا نه)
      <input name="title" value="{{ old('title', $record->title) }}" maxlength="255">
      @error('title')<span class="adm-error">{{ $message }}</span>@enderror
    </label>
    @unless ($isLink)
    <label class="adm-field">نشانی صفحهٔ محتوا (slug؛ خالی = ساخته می‌شود: از عنوان، وگرنه نام)
      <input name="slug" value="{{ old('slug', $record->slug) }}" maxlength="160" dir="ltr">
      @error('slug')<span class="adm-error">{{ $message }}</span>@enderror
    </label>
    @endunless
    <label class="adm-field">زبان
      <select name="language" required>@foreach ($locales as $locale)<option value="{{ $locale->code }}" @selected(old('language', $record->language) === $locale->code)>{{ $locale->name }}</option>@endforeach</select>
      @error('language')<span class="adm-error">{{ $message }}</span>@enderror
    </label>
    @if ($isLink)
    <label class="adm-field">نشانی لینک (آدرس، tel:، mailto:)
      <input name="url" value="{{ old('url', $record->url) }}" required maxlength="2048" dir="ltr">
      @error('url')<span class="adm-error">{{ $message }}</span>@enderror
    </label>
    @else
    <label class="adm-field">با کلیک کجا برود؟
      <select name="link_mode">
        <option value="detail" @selected(old('link_mode', $record->link_mode) !== 'external')>صفحهٔ محتوای خودش</option>
        <option value="external" @selected(old('link_mode', $record->link_mode) === 'external')>منبع خارجی (نشانی زیر)</option>
      </select>
    </label>
    <label class="adm-field">منبع خارجی (آدرس، tel:، mailto:)
      <input name="url" value="{{ old('url', $record->url) }}" maxlength="2048" dir="ltr">
      @error('url')<span class="adm-error">{{ $message }}</span>@enderror
    </label>
    @endif
    <label class="adm-field">آیکن (نام آیکن Lucide یا کلاس)
      <input name="icon" value="{{ old('icon', $record->icon) }}" maxlength="100" dir="ltr">
    </label>
    <label class="adm-field">تاریخ (به وقت {{ config('cms.display_timezone') }})
      <input type="datetime-local" name="record_date" value="{{ old('record_date', $recordDate) }}" dir="ltr">
      @error('record_date')<span class="adm-error">{{ $message }}</span>@enderror
    </label>
    <label class="adm-field">وضعیت
      <select name="status" required>
        @foreach (['draft' => 'پیش‌نویس', 'published' => 'منتشرشده', 'scheduled' => 'زمان‌بندی‌شده', 'archived' => 'بایگانی'] as $value => $statusLabel)
          <option value="{{ $value }}" @selected(old('status', $record->status->value) === $value)>{{ $statusLabel }}</option>
        @endforeach
      </select>
    </label>
    <label class="adm-field">زمان انتشار (برای «زمان‌بندی‌شده»)
      <input type="datetime-local" name="publish_at" value="{{ old('publish_at', $publishAt) }}" dir="ltr">
      @error('publish_at')<span class="adm-error">{{ $message }}</span>@enderror
    </label>
  </div>

  @unless ($isLink)
  <div class="adm-form" data-tab="محتوا" data-tab-icon="type">
    <label class="adm-field">خلاصه
      <textarea name="summary" rows="3">{{ old('summary', $record->summary) }}</textarea>
      @error('summary')<span class="adm-error">{{ $message }}</span>@enderror
    </label>
    {{-- a div, not a <label>: a label hands every click inside the editor to the textarea and the selection is lost --}}
    <div class="adm-editor"><span>محتوا</span>
      <textarea name="content" rows="14" data-richtext>{{ old('content', $record->content) }}</textarea>
    </div>
  </div>
  @endunless

  <div class="adm-form" data-tab="دسته‌بندی‌ها" data-tab-icon="tag">
    <x-admin.picker name="categories" label="دسته‌بندی‌ها (فقط دسته‌های انتهایی)" :options="$categoryOptions" :selected="old('categories', $categoryIds)" />
    @error('categories')<span class="adm-error">{{ $message }}</span>@enderror
    <label class="adm-field">کلمات کلیدی (با ویرگول جدا کنید)
      <input name="keywords" value="{{ old('keywords', $keywords) }}" maxlength="1000">
    </label>
  </div>

  <div class="adm-form" data-tab="رسانه‌ها و پیوست‌ها" data-tab-icon="paperclip">
    <x-admin.attachments :items="$attached" :featured="old('featured_id', $featuredId)" />
    @error('featured_id')<span class="adm-error">{{ $message }}</span>@enderror
  </div>

  @include('admin.partials.form-foot', ['back' => route('admin.records', $type)])
</form>

@if ($record->exists)
<div data-tab="نسخه‌ها" data-tab-icon="history">
  @include('admin.partials.revisions', ['revisions' => $revisions, 'restoreRoute' => 'admin.records.restore', 'item' => $record])
</div>
@endif
</div>
@endsection
