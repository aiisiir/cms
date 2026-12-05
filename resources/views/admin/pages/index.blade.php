{{--
    Page tree: expand/collapse, right-click (or the ⋯ button) on a page for view / edit / layout / copy / move.

    Called by : App\Http\Controllers\Admin\PageAdminController::index()
    Extends   : admin.layout.  Data: byParent (pages grouped by parent id, 0 = top level), targets (all pages as [Page, depth], for the dialogs), locales.
    Includes  : admin.partials.list-filter (any filter shows a flat list), admin.pages.node (one level, recursive), admin.pages.transfer (copy and move dialogs).
--}}
@extends('admin.layout')
@section('title', 'صفحه‌ها')
@section('content')
@php($status = ['draft' => 'پیش‌نویس', 'published' => 'منتشرشده', 'scheduled' => 'زمان‌بندی‌شده', 'archived' => 'بایگانی'])
<div class="adm-toolbar"><a class="adm-btn" href="{{ route('admin.pages.create') }}"><x-admin.icon name="plus" />صفحهٔ جدید</a></div>
@error('transfer')<p class="adm-error" role="alert">{{ $message }}</p>@enderror
@include('admin.partials.list-filter', ['action' => route('admin.pages'), 'sorts' => null, 'filters' => ['status' => ['label' => 'وضعیت', 'options' => $status], 'language' => ['label' => 'زبان', 'options' => $locales]]])
<div class="adm-card">
  <div class="adm-tree-head" aria-hidden="true"><span class="adm-tree-spacer"></span><span class="adm-tree-title">نام صفحه</span><span class="adm-tree-status">وضعیت</span><span class="adm-tree-meta">نشانی</span><span class="adm-tree-actions">اقدامات</span></div>
  @if ($byParent->get(0, collect())->isEmpty())
    <p>هنوز صفحه‌ای ساخته نشده است.</p>
  @else
    @include('admin.pages.node', ['pages' => $byParent->get(0), 'byParent' => $byParent, 'status' => $status])
  @endif
</div>
@include('admin.pages.transfer', ['targets' => $targets])
@endsection
