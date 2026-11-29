{{--
    Page tree.

    Called by : App\Http\Controllers\Admin\PageAdminController::index()
    Extends   : admin.layout.  Data: rows = list of [Page, depth], locales.  Includes: admin.partials.list-filter (any filter shows a flat list).
--}}
@extends('admin.layout')
@section('title', 'صفحه‌ها')
@section('content')
<p><a class="adm-btn" href="{{ route('admin.pages.create') }}">صفحهٔ جدید</a></p>
@php($status = ['draft' => 'پیش‌نویس', 'published' => 'منتشرشده', 'scheduled' => 'زمان‌بندی‌شده', 'archived' => 'بایگانی'])
@include('admin.partials.list-filter', ['action' => route('admin.pages'), 'sorts' => null, 'filters' => ['status' => ['label' => 'وضعیت', 'options' => $status], 'language' => ['label' => 'زبان', 'options' => $locales]]])
<table class="adm-table">
  <thead><tr><th>عنوان</th><th>نشانی</th><th>زبان</th><th>وضعیت</th><th></th></tr></thead>
  <tbody>
  @forelse ($rows as [$page, $depth])
    <tr>
      <td><span class="adm-indent-{{ min($depth, 6) }}"><a href="{{ route('admin.pages.edit', $page) }}">{{ $page->title ?: $page->name }}</a></span>@if ($page->is_home) <span class="adm-badge">صفحهٔ اصلی</span>@endif</td>
      <td dir="ltr">/{{ $page->language }}/{{ $page->slug }}</td>
      <td>{{ $page->language }}</td>
      <td><span class="adm-badge adm-badge-{{ $page->status->value }}">{{ $status[$page->status->value] }}</span></td>
      <td><a href="{{ route('admin.pages.layout', $page) }}">چیدمان</a></td>
    </tr>
  @empty
    <tr><td colspan="5">هنوز صفحه‌ای ساخته نشده است.</td></tr>
  @endforelse
  </tbody>
</table>
@endsection
