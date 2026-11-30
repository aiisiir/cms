{{--
    Rename / delete a collection.

    Called by : App\Http\Controllers\Admin\CollectionAdminController::edit()
    Extends   : admin.layout.  Data: collection, records (count), modules (count of modules reading it), detailViews (views of type record_page).
    Posts to  : admin.collections.update / .destroy.
--}}
@extends('admin.layout')
@section('title', 'ویرایش مجموعه: '.$collection->title)
@section('content')
@if (session('status'))<p class="adm-ok" role="status">{{ session('status') }}</p>@endif
@error('delete')<p class="adm-error" role="alert">{{ $message }}</p>@enderror
<p>{{ $records }} رکورد در این مجموعه است و {{ $modules }} ماژول از آن می‌خواند. تغییر عنوان، نام یا نوع داده روی آن‌ها اثری ندارد، چون با شناسه به مجموعه وصل‌اند.</p>
<form method="post" action="{{ route('admin.collections.update', $collection) }}" class="adm-card adm-form">
  @csrf @method('PUT')
  <label class="adm-field">عنوان<input name="title" value="{{ old('title', $collection->title) }}" required maxlength="255">@error('title')<span class="adm-error">{{ $message }}</span>@enderror</label>
  <label class="adm-field">نام<input name="name" value="{{ old('name', $collection->name) }}" required maxlength="100" dir="ltr">@error('name')<span class="adm-error">{{ $message }}</span>@enderror</label>
  <label class="adm-field">نوع داده<input name="type_key" value="{{ old('type_key', $collection->type_key) }}" required maxlength="60" dir="ltr">@error('type_key')<span class="adm-error">{{ $message }}</span>@enderror</label>
  <label class="adm-field">نمای صفحهٔ محتوا (چیدمان یک رکورد روی صفحهٔ خودش؛ جای آن در قالب <bdi dir="ltr">[{RECORD}]</bdi> است)
    <select name="detail_view_id"><option value="">پیش‌فرض</option>@foreach ($detailViews as $v)<option value="{{ $v->id }}" @selected((int) old('detail_view_id', $collection->detail_view_id) === $v->id)>{{ $v->title }}</option>@endforeach</select>
    @error('detail_view_id')<span class="adm-error">{{ $message }}</span>@enderror
  </label>
  <div class="adm-actions"><button type="submit" class="adm-btn">ذخیره</button> <a href="{{ route('admin.collections') }}">بازگشت</a></div>
</form>
<details class="adm-card">
  <summary>حذف مجموعه</summary>
  <form method="post" action="{{ route('admin.collections.destroy', $collection) }}">@csrf @method('DELETE')
    <p>فقط وقتی خالی است و هیچ ماژولی از آن نمی‌خواند.</p>
    <button type="submit" class="adm-btn adm-btn-danger">حذف مجموعه</button>
  </form>
</details>
@endsection
