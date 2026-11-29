{{--
    Create / edit a category.

    Called by : App\Http\Controllers\Admin\CategoryAdminController::create()/edit()
    Extends   : admin.layout.  Data: category, collections, locales, parents.
    Posts to  : admin.categories.store / .update / .destroy.
--}}
@extends('admin.layout')
@section('title', $category->exists ? 'ویرایش دسته: '.$category->title : 'دستهٔ جدید')
@section('content')
@if (session('status'))<p class="adm-ok" role="status">{{ session('status') }}</p>@endif
<form method="post" action="{{ $category->exists ? route('admin.categories.update', $category) : route('admin.categories.store') }}" class="adm-card adm-form">
  @csrf @if ($category->exists) @method('PUT') @endif
  <label class="adm-field">عنوان<input name="title" value="{{ old('title', $category->title) }}" required maxlength="255">@error('title')<span class="adm-error">{{ $message }}</span>@enderror</label>
  <label class="adm-field">نام<input name="name" value="{{ old('name', $category->name) }}" required maxlength="100" dir="ltr">@error('name')<span class="adm-error">{{ $message }}</span>@enderror</label>
  <label class="adm-field">زبان<select name="language">@foreach ($locales as $l)<option value="{{ $l->code }}" @selected(old('language', $category->language) === $l->code)>{{ $l->name }}</option>@endforeach</select></label>
  <label class="adm-field">والد (خالی = ریشه)
    <select name="parent_id"><option value="">—</option>@foreach ($parents as $p)<option value="{{ $p->id }}" @selected((int) old('parent_id', $category->parent_id) === $p->id)>{{ $p->title }}</option>@endforeach</select>@error('parent_id')<span class="adm-error">{{ $message }}</span>@enderror</label>
  <label class="adm-field">مجموعه (فقط برای دستهٔ ریشه؛ زیردسته از والدش پیروی می‌کند)
    <select name="collection_id"><option value="">مشترک بین همهٔ مجموعه‌ها</option>@foreach ($collections as $c)<option value="{{ $c->id }}" @selected((int) old('collection_id', $category->collection_id) === $c->id)>{{ $c->title }}</option>@endforeach</select></label>
  <div class="adm-actions"><button type="submit" class="adm-btn">ذخیره</button> <a href="{{ route('admin.categories') }}">بازگشت</a></div>
</form>
@if ($category->exists)
<details class="adm-card">
  <summary>حذف دسته</summary>
  @error('delete')<p class="adm-error" role="alert">{{ $message }}</p>@enderror
  <form method="post" action="{{ route('admin.categories.destroy', $category) }}">@csrf @method('DELETE')<button type="submit" class="adm-btn adm-btn-danger">حذف</button></form>
</details>
@endif
@endsection
