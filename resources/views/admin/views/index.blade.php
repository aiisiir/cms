{{--
    Module views list (super admin). Search covers title, name and the markup/css/js text.

    Called by : App\Http\Controllers\Admin\ViewAdminController::index()
    Extends   : admin.layout.  Data: views (paginator), types.  Includes: admin.partials.list-filter.
    Links to  : admin.views.create / .edit / .duplicate.
--}}
@extends('admin.layout')
@section('title', 'نماها')
@section('content')
<div class="adm-toolbar"><a class="adm-btn" href="{{ route('admin.views.create') }}"><x-admin.icon name="plus" />نمای جدید</a></div>
@include('admin.partials.list-filter', ['action' => route('admin.views'), 'filters' => ['module_type' => ['label' => 'نوع ماژول', 'options' => array_combine($types, $types)]], 'sorts' => ['id' => 'تاریخ ساخت', 'title' => 'عنوان', 'name' => 'نام']])
<table class="adm-table">
  <thead><tr><th>عنوان</th><th>نام</th><th>نوع ماژول</th><th>اقدامات</th></tr></thead>
  <tbody>
  @forelse ($views as $v)
    <tr>
      <td><span class="adm-clip" title="{{ $v->title }}">{{ $v->title }}</span>@if ($v->is_preset) (آماده)@endif</td>
      <td dir="ltr">{{ $v->name }}</td>
      <td dir="ltr">{{ $v->module_type ?? '—' }}</td>
      <td class="adm-tree-actions">@include('admin.partials.row-actions', ['edit' => route('admin.views.edit', $v), 'duplicate' => route('admin.views.duplicate', $v), 'delete' => $v->is_preset ? null : [route('admin.views.destroy', $v), 'نما حذف شود؟ ماژول‌هایی که از آن استفاده می‌کنند به نمای پیش‌فرض برمی‌گردند.']])</td>
    </tr>
  @empty
    <tr><td colspan="4">نمایی نیست.</td></tr>
  @endforelse
  </tbody>
</table>
{{ $views->links() }}
@endsection
