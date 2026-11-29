{{--
    Roles list (super admin).

    Called by : App\Http\Controllers\Admin\RoleAdminController::index()
    Extends   : admin.layout.  Data: roles (with users_count).  Links to: admin.roles.create / .edit.
--}}
@extends('admin.layout')
@section('title', 'نقش‌ها')
@section('content')
@if (session('status'))<p class="adm-ok" role="status">{{ session('status') }}</p>@endif
<p><a class="adm-btn" href="{{ route('admin.roles.create') }}">نقش جدید</a></p>
<table class="adm-table">
  <thead><tr><th>نقش</th><th>کلید</th><th>کاربران</th></tr></thead>
  <tbody>
  @foreach ($roles as $r)
    <tr><td><a href="{{ route('admin.roles.edit', $r) }}">{{ $r->name }}</a>@if ($r->is_system) (سیستمی)@endif</td><td dir="ltr">{{ $r->key }}</td><td>{{ $r->users_count }}</td></tr>
  @endforeach
  </tbody>
</table>
@endsection
