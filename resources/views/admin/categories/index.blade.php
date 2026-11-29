{{--
    Category tree (indented by depth).

    Called by : App\Http\Controllers\Admin\CategoryAdminController::index()
    Extends   : admin.layout.  Data: rows = list of [Category, depth], collections (id => title).
    Links to  : admin.categories.create / .edit.
--}}
@extends('admin.layout')
@section('title', 'دسته‌بندی‌ها')
@section('content')
@if (session('status'))<p class="adm-ok" role="status">{{ session('status') }}</p>@endif
<p><a class="adm-btn" href="{{ route('admin.categories.create') }}">دستهٔ جدید</a></p>
<table class="adm-table">
  <thead><tr><th>دسته</th><th>نام</th><th>زبان</th><th>مجموعه</th></tr></thead>
  <tbody>
  @forelse ($rows as [$c, $depth])
    <tr>
      <td><span class="adm-indent-{{ min($depth, 6) }}"><a href="{{ route('admin.categories.edit', $c) }}">{{ $c->title }}</a></span></td>
      <td dir="ltr">{{ $c->name }}</td>
      <td dir="ltr">{{ $c->language }}</td>
      <td>{{ $c->collection_id ? $collections[$c->collection_id] ?? '' : 'مشترک' }}</td>
    </tr>
  @empty
    <tr><td colspan="4">دسته‌ای نیست.</td></tr>
  @endforelse
  </tbody>
</table>
@endsection
