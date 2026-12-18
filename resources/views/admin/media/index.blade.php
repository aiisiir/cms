{{--
    Media library: upload area (drag & drop) and the grid of files.

    Called by : App\Http\Controllers\Admin\MediaAdminController::index()
    Extends   : admin.layout.  Data: assets (paginator), maxKb.  Includes: admin.partials.list-filter.
    Posts to  : admin.media.store.  Links to: admin.media.edit.
    JS        : public/admin/admin.js [data-dropzone] uploads dropped files with fetch (JSON) and reloads;
                without JS the file input + button below work as a normal form.
    Thumbnails: /media/{id}/{file}?w=200&h=200 (MediaController resizes and caches).
--}}
@extends('admin.layout')
@section('title', 'رسانه')
@section('content')
@error('upload')<p class="adm-error" role="alert">{{ $message }}</p>@enderror
@error('files')<p class="adm-error" role="alert">{{ $message }}</p>@enderror
@error('files.*')<p class="adm-error" role="alert">{{ $message }}</p>@enderror

<form method="post" action="{{ route('admin.media.store') }}" enctype="multipart/form-data" class="adm-card adm-dropzone" data-dropzone>
  @csrf
  <p>فایل‌ها را اینجا بکشید و رها کنید، یا انتخاب کنید (حداکثر {{ number_format($maxKb) }} کیلوبایت برای هر فایل، ۲۰ فایل در هر بار).</p>
  <input type="file" name="files[]" multiple required>
  <button type="submit" class="adm-btn">بارگذاری</button>
  <p class="adm-dropzone-status" data-dropzone-status role="status"></p>
</form>

@include('admin.partials.list-filter', ['action' => route('admin.media'), 'filters' => ['kind' => ['label' => 'نوع', 'options' => ['image' => 'تصویر', 'file' => 'سند', 'video' => 'ویدیو', 'audio' => 'صوت']]], 'sorts' => ['id' => 'تاریخ بارگذاری', 'name' => 'نام', 'size' => 'حجم', 'kind' => 'نوع']])

<ul class="adm-grid">
  @forelse ($assets as $asset)
    <li class="adm-card adm-tile">
      <a href="{{ route('admin.media.edit', $asset) }}">
        @if ($asset->kind === 'image')
          <img src="{{ $asset->controllerUrl() }}?w=200&amp;h=200" alt="{{ $asset->alt }}" loading="lazy" width="200" height="200">
        @else
          <span class="adm-tile-type" dir="ltr">.{{ $asset->format() }}</span>
        @endif
        <span class="adm-tile-name" title="{{ $asset->title ?: $asset->name }}">{{ $asset->title ?: $asset->name }}</span>
      </a>
      <button type="button" class="adm-iconbtn" data-copy="{{ $asset->url() }}" title="کپی لینک" aria-label="کپی لینک"><x-admin.icon name="link" /></button>
      <form method="post" action="{{ route('admin.media.destroy', $asset) }}" class="adm-inline">@csrf @method('DELETE')<button type="submit" class="adm-iconbtn is-danger" data-confirm="فایل به زباله‌دان برود؟ اگر جایی استفاده شود حذف نمی‌شود." title="حذف" aria-label="حذف"><x-admin.icon name="trash-2" /></button></form>
    </li>
  @empty
    <li>هنوز فایلی نیست.</li>
  @endforelse
</ul>
{{ $assets->links() }}
@endsection
