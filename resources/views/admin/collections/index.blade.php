{{--
    Collections (named lists of records) and the form that adds one.

    Called by : App\Http\Controllers\Admin\CollectionAdminController::index()
    Extends   : admin.layout.  Data: collections (with records_count).
    Posts to  : admin.collections.store.  Links to: admin.records (the records of a collection), admin.collections.edit.
--}}
@extends('admin.layout')
@section('title', 'مجموعه‌ها و رکوردها')
@section('content')
@if (session('status'))<p class="adm-ok" role="status">{{ session('status') }}</p>@endif
<table class="adm-table">
  <thead><tr><th>مجموعه</th><th>نام</th><th>نوع داده</th><th>رکورد</th><th></th></tr></thead>
  <tbody>
  @forelse ($collections as $collection)
    <tr>
      <td><a href="{{ route('admin.records', $collection) }}">{{ $collection->title }}</a></td>
      <td dir="ltr">{{ $collection->name }}</td>
      <td dir="ltr">{{ $collection->type_key }}</td>
      <td>{{ $collection->records_count }}</td>
      <td><a href="{{ route('admin.collections.edit', $collection) }}">ویرایش</a></td>
    </tr>
  @empty
    <tr><td colspan="5">هنوز مجموعه‌ای نیست؛ از فرم زیر بسازید.</td></tr>
  @endforelse
  </tbody>
</table>

<form method="post" action="{{ route('admin.collections.store') }}" class="adm-card adm-form">
  @csrf
  <h2 class="adm-part-title">مجموعهٔ جدید</h2>
  <label class="adm-field">عنوان
    <input name="title" value="{{ old('title') }}" required maxlength="255">
    @error('title')<span class="adm-error">{{ $message }}</span>@enderror
  </label>
  <label class="adm-field">نام (انگلیسی کوچک، عدد، - و _)
    <input name="name" value="{{ old('name') }}" required maxlength="100" dir="ltr">
    @error('name')<span class="adm-error">{{ $message }}</span>@enderror
  </label>
  <label class="adm-field">نوع داده (مثلاً news، link، contact)
    <input name="type_key" value="{{ old('type_key') }}" required maxlength="60" dir="ltr">
    @error('type_key')<span class="adm-error">{{ $message }}</span>@enderror
  </label>
  <div class="adm-actions"><button type="submit" class="adm-btn">ساخت</button></div>
</form>
@endsection
