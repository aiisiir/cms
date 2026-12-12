{{--
    Roles list (super admin).

    Called by : App\Http\Controllers\Admin\RoleAdminController::index()
    Extends   : admin.layout.  Data: roles (with users_count).  Links to: admin.roles.create / .edit.
--}}
@extends('admin.layout')
@section('title', 'نقش‌ها')
@section('content')
<div class="adm-toolbar"><a class="adm-btn" href="{{ route('admin.roles.create') }}"><x-admin.icon name="plus" />نقش جدید</a></div>
<table class="adm-table">
  <thead><tr><th>نقش</th><th>کلید</th><th>کاربران</th><th>اقدامات</th></tr></thead>
  <tbody>
  @foreach ($roles as $r)
    <tr><td>{{ $r->name }}@if ($r->is_system) (سیستمی)@endif</td><td dir="ltr">{{ $r->key }}</td><td>{{ $r->users_count }}</td><td>@include('admin.partials.row-actions', ['edit' => route('admin.roles.edit', $r), 'duplicate' => null, 'delete' => $r->is_system ? null : [route('admin.roles.destroy', $r), 'نقش حذف شود؟ اگر کاربری آن را داشته باشد حذف نمی‌شود.']])</td></tr>
  @endforeach
  </tbody>
</table>
@endsection
