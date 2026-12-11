{{--
    Modules list.

    Called by : App\Http\Controllers\Admin\ModuleAdminController::index()
    Extends   : admin.layout.  Data: modules (paginator, with placements_count), types.  Includes: admin.partials.list-filter.
    Links to  : admin.modules.create / .edit.
--}}
@extends('admin.layout')
@section('title', 'ماژول‌ها')
@section('content')
<div class="adm-toolbar"><a class="adm-btn" href="{{ route('admin.modules.create') }}"><x-admin.icon name="plus" />ماژول جدید</a></div>
@include('admin.partials.list-filter', ['action' => route('admin.modules'), 'filters' => ['type_key' => ['label' => 'نوع', 'options' => array_combine($types, $types)]], 'sorts' => ['id' => 'تاریخ ساخت', 'title' => 'عنوان', 'type_key' => 'نوع']])
<table class="adm-table">
  <thead><tr><th>شناسه</th><th>عنوان</th><th>نوع</th><th>جایگاه‌ها</th><th>فعال</th><th>اقدامات</th></tr></thead>
  <tbody>
  @forelse ($modules as $m)
    <tr>
      <td>{{ $m->id }}</td>
      <td>{{ $m->title ?: '(بدون عنوان)' }}</td>
      <td dir="ltr">{{ $m->type_key }}</td>
      <td>{{ $m->placements_count }}</td>
      <td>{{ $m->is_enabled ? 'بله' : 'خیر' }}</td>
      <td><a class="adm-iconbtn" href="{{ route('admin.modules.edit', $m) }}" title="ویرایش" aria-label="ویرایش"><x-admin.icon name="pencil" /></a><form method="post" action="{{ route('admin.modules.duplicate', $m) }}" class="adm-inline">@csrf<button type="submit" class="adm-iconbtn" title="کپی (نسخهٔ مستقل)" aria-label="کپی"><x-admin.icon name="copy" /></button></form></td>
    </tr>
  @empty
    <tr><td colspan="6">ماژولی نیست.</td></tr>
  @endforelse
  </tbody>
</table>
{{ $modules->links() }}
@endsection
