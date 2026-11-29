{{--
    Modules list.

    Called by : App\Http\Controllers\Admin\ModuleAdminController::index()
    Extends   : admin.layout.  Data: modules (paginator, with placements_count), types.  Includes: admin.partials.list-filter.
    Links to  : admin.modules.create / .edit.
--}}
@extends('admin.layout')
@section('title', 'ماژول‌ها')
@section('content')
@if (session('status'))<p class="adm-ok" role="status">{{ session('status') }}</p>@endif
<p><a class="adm-btn" href="{{ route('admin.modules.create') }}">ماژول جدید</a></p>
@include('admin.partials.list-filter', ['action' => route('admin.modules'), 'filters' => ['type_key' => ['label' => 'نوع', 'options' => array_combine($types, $types)]], 'sorts' => ['id' => 'تاریخ ساخت', 'title' => 'عنوان', 'type_key' => 'نوع']])
<table class="adm-table">
  <thead><tr><th>شناسه</th><th>عنوان</th><th>نوع</th><th>جایگاه‌ها</th><th>فعال</th></tr></thead>
  <tbody>
  @forelse ($modules as $m)
    <tr>
      <td>{{ $m->id }}</td>
      <td><a href="{{ route('admin.modules.edit', $m) }}">{{ $m->title ?: '(بدون عنوان)' }}</a></td>
      <td dir="ltr">{{ $m->type_key }}</td>
      <td>{{ $m->placements_count }}</td>
      <td>{{ $m->is_enabled ? 'بله' : 'خیر' }}</td>
    </tr>
  @empty
    <tr><td colspan="5">ماژولی نیست.</td></tr>
  @endforelse
  </tbody>
</table>
{{ $modules->links() }}
@endsection
