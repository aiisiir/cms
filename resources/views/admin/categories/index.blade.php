{{--
    Category tree: expand/collapse; right-click (or ⋯) a category for edit / new sub-category / delete.

    Called by : App\Http\Controllers\Admin\CategoryAdminController::index()
    Extends   : admin.layout.  Data: byParent (categories grouped by parent id, 0 = top level).  Includes: admin.categories.node (recursive).
--}}
@extends('admin.layout')
@section('title', 'دسته‌بندی‌ها')
@section('content')
<div class="adm-toolbar"><a class="adm-btn" href="{{ route('admin.categories.create') }}"><x-admin.icon name="plus" />دستهٔ جدید</a></div>
@error('delete')<p class="adm-error" role="alert">{{ $message }}</p>@enderror
<div class="adm-card">
  <div class="adm-tree-head" aria-hidden="true"><span class="adm-tree-spacer"></span><span class="adm-tree-title">عنوان</span><span class="adm-tree-meta">نام · زبان</span><span class="adm-tree-actions">اقدامات</span></div>
  @if ($byParent->get(0, collect())->isEmpty())
    <p>دسته‌ای نیست.</p>
  @else
    @include('admin.categories.node', ['categories' => $byParent->get(0), 'byParent' => $byParent])
  @endif
</div>
@endsection
