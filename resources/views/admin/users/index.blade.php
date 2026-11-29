{{--
    Users list.

    Called by : App\Http\Controllers\Admin\UserAdminController::index()
    Extends   : admin.layout.  Data: users (paginator, with role), roles (id => name).  Includes: admin.partials.list-filter.
    Links to  : admin.users.create / .edit.
--}}
@extends('admin.layout')
@section('title', 'کاربران')
@section('content')
@if (session('status'))<p class="adm-ok" role="status">{{ session('status') }}</p>@endif
<p><a class="adm-btn" href="{{ route('admin.users.create') }}">کاربر جدید</a></p>
@include('admin.partials.list-filter', ['action' => route('admin.users'), 'filters' => ['role_id' => ['label' => 'نقش', 'options' => $roles], 'is_active' => ['label' => 'وضعیت', 'options' => ['1' => 'فعال', '0' => 'غیرفعال']]], 'sorts' => ['id' => 'تاریخ ساخت', 'name' => 'نام', 'last_login_at' => 'آخرین ورود']])
<table class="adm-table">
  <thead><tr><th>نام</th><th>ایمیل</th><th>نقش</th><th>وضعیت</th></tr></thead>
  <tbody>
  @foreach ($users as $u)
    <tr>
      <td><a href="{{ route('admin.users.edit', $u) }}">{{ $u->name }}</a></td>
      <td dir="ltr">{{ $u->email }}</td>
      <td>{{ $u->role->name }}</td>
      <td>{{ $u->is_active ? 'فعال' : 'غیرفعال' }}</td>
    </tr>
  @endforeach
  </tbody>
</table>
{{ $users->links() }}
@endsection
