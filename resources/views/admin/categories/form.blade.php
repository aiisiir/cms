{{--
    Create / edit a category.

    Called by : App\Http\Controllers\Admin\CategoryAdminController::create()/edit()
    Extends   : admin.layout.  Data: category, locales, parents, siblings.
    Posts to  : admin.categories.store / .update; delete: admin.categories.destroy (toolbar).
--}}
@extends('admin.layout')
@section('title', $category->exists ? 'ویرایش دسته: '.$category->title : 'دستهٔ جدید')
@section('aside')
@include('admin.partials.siblings', ['title' => 'دسته‌ها', 'items' => $siblings, 'current' => $category->id, 'create' => route('admin.categories.create')])
@endsection
@section('content')
@include('admin.partials.toolbar', [
  'form' => 'category-form', 'back' => route('admin.categories'),
  'delete' => $category->exists ? [route('admin.categories.destroy', $category), 'دسته حذف شود؟ فقط اگر زیردسته و موردی وصل به آن نباشد حذف می‌شود.'] : null,
])
<div class="adm-card" data-tabs>
<form method="post" id="category-form" action="{{ $category->exists ? route('admin.categories.update', $category) : route('admin.categories.store') }}" class="adm-form adm-form-wide">
  @csrf @if ($category->exists) @method('PUT') @endif
  <div class="adm-form" data-tab="اطلاعات" data-tab-icon="tag">
    <label class="adm-field">عنوان<input name="title" value="{{ old('title', $category->title) }}" required maxlength="255">@error('title')<span class="adm-error">{{ $message }}</span>@enderror</label>
    <label class="adm-field">نام<input name="name" value="{{ old('name', $category->name) }}" required maxlength="100">@error('name')<span class="adm-error">{{ $message }}</span>@enderror</label>
    <label class="adm-field">زبان<select name="language">@foreach ($locales as $l)<option value="{{ $l->code }}" @selected(old('language', $category->language) === $l->code)>{{ $l->name }}</option>@endforeach</select></label>
    <label class="adm-field">والد (خالی = ریشه)
      <select name="parent_id"><option value="">—</option>@foreach ($parents as $p)<option value="{{ $p->id }}" @selected((int) old('parent_id', $category->parent_id) === $p->id)>{{ $p->title }}</option>@endforeach</select>@error('parent_id')<span class="adm-error">{{ $message }}</span>@enderror</label>
  </div>
  @include('admin.partials.form-foot', ['back' => route('admin.categories')])
</form>
</div>
@endsection
