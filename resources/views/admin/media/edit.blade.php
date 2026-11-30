{{--
    One file: preview, technical facts, texts, delete.

    Called by : App\Http\Controllers\Admin\MediaAdminController::edit()
    Extends   : admin.layout.  Data: asset, locales, usage (how many records attach it), users (those records), embedded (items whose text links it).
    Posts to  : admin.media.update / .destroy / .everywhere.
--}}
@extends('admin.layout')
@section('title', $asset->title ?: $asset->name)
@section('content')
@if (session('status'))<p class="adm-ok" role="status">{{ session('status') }}</p>@endif
@error('delete')<p class="adm-error" role="alert">{{ $message }}</p>@enderror

<div class="adm-card">
  @if ($asset->kind === 'image')<img src="{{ $asset->controllerUrl() }}?w=600" alt="{{ $asset->alt }}" class="adm-preview">@endif
  <dl class="adm-facts" dir="ltr">
    <dt>url</dt><dd>{{ $asset->url() }}</dd>
    <dt>type / mime / format</dt><dd>{{ $asset->kind }} / {{ $asset->mime }} / {{ $asset->format() }}</dd>
    <dt>size</dt><dd>{{ number_format($asset->size) }} bytes</dd>
    @if ($asset->width)<dt>dimension</dt><dd>{{ $asset->width }} x {{ $asset->height }}</dd>@endif
    <dt>original name</dt><dd>{{ $asset->original_name }}</dd>
    <dt>used by</dt><dd>{{ $usage }}</dd>
  </dl>
</div>

<form method="post" action="{{ route('admin.media.update', $asset) }}" class="adm-card adm-form">
  @csrf @method('PUT')
  <label class="adm-field">نام (اجباری)
    <input name="name" value="{{ old('name', $asset->name) }}" required maxlength="160">
    @error('name')<span class="adm-error">{{ $message }}</span>@enderror
  </label>
  <label class="adm-field">عنوان (اختیاری)
    <input name="title" value="{{ old('title', $asset->title) }}" maxlength="255">
  </label>
  <label class="adm-field">متن جایگزین (alt، برای تصویر)
    <input name="alt" value="{{ old('alt', $asset->alt) }}" maxlength="255">
  </label>
  <label class="adm-field">توضیح
    <textarea name="summary" rows="3">{{ old('summary', $asset->summary) }}</textarea>
  </label>
  @if (in_array($asset->kind, ['video', 'audio'], true))
  <label class="adm-field">مدت (ثانیه)
    <input type="number" name="duration" min="0" value="{{ old('duration', $asset->duration) }}" dir="ltr">
  </label>
  @endif
  <label class="adm-field">زبان
    <select name="language" required>@foreach ($locales as $locale)<option value="{{ $locale->code }}" @selected(old('language', $asset->language) === $locale->code)>{{ $locale->name }}</option>@endforeach</select>
  </label>
  <div class="adm-actions"><button type="submit" class="adm-btn">ذخیره</button> <a href="{{ route('admin.media') }}">بازگشت</a></div>
</form>

<details class="adm-card" @open($errors->has('delete') || $errors->has('confirm'))>
  <summary>حذف فایل</summary>
  @error('delete')<p class="adm-error" role="alert">{{ $message }}</p>@enderror
  @if ($usage === 0 && $embedded->isEmpty())
    <form method="post" action="{{ route('admin.media.destroy', $asset) }}">@csrf @method('DELETE')<p>فایل به زباله‌دان می‌رود و تا {{ config('cms.trash_days') }} روز قابل بازگردانی است.</p><button type="submit" class="adm-btn adm-btn-danger">حذف فایل</button></form>
  @else
    <p>این فایل استفاده شده است:</p>
    <ul>
      @foreach ($users as $r)<li>@if ($r->trashed()){{ $r->name }}@if($r->title) ({{ $r->title }})@endif (در زباله‌دان)@else<a href="{{ route('admin.records.edit', $r) }}">{{ $r->name }}@if($r->title) ({{ $r->title }})@endif</a>@endif — به‌عنوان پیوست</li>@endforeach
      @foreach ($embedded as $e)<li>{{ $e->name }}@if($e->title) ({{ $e->title }})@endif — درون متن</li>@endforeach
    </ul>
    @if ($embedded->isNotEmpty())
      <p>چون داخل متن لینک شده، حذف مجاز نیست؛ ابتدا از متن بردارید.</p>
    @else
      @error('confirm')<p class="adm-error" role="alert">{{ $message }}</p>@enderror
      <form method="post" action="{{ route('admin.media.everywhere', $asset) }}">@csrf @method('DELETE')
        <label><input type="checkbox" name="confirm" value="1"> می‌دانم که فایل از همهٔ رکوردهای بالا جدا می‌شود (در رکوردهای بازگردانی‌شده هم نمی‌ماند) و به زباله‌دان می‌رود.</label>
        <button type="submit" class="adm-btn adm-btn-danger">جدا کردن از همه و حذف</button></form>
    @endif
  @endif
</details>
@endsection
