{{--
    Users list.

    Called by : App\Http\Controllers\Admin\UserAdminController::index()
    Extends   : admin.layout.  Data: users (paginator, with role), roles (id => name).  Includes: admin.partials.list-filter.
    Links to  : admin.users.create / .edit.
--}}
@extends('admin.layout')
@section('title', 'کاربران')
@section('content')
<div class="adm-toolbar"><a class="adm-btn" href="{{ route('admin.users.create') }}"><x-admin.icon name="plus" />کاربر جدید</a></div>
@include('admin.partials.list-filter', ['action' => route('admin.users'), 'filters' => ['role_id' => ['label' => 'نقش', 'options' => $roles], 'is_active' => ['label' => 'وضعیت', 'options' => ['1' => 'فعال', '0' => 'غیرفعال']]], 'sorts' => ['id' => 'تاریخ ساخت', 'name' => 'نام', 'last_login_at' => 'آخرین ورود']])
<table class="adm-table">
  <thead><tr><th>نام</th><th>ایمیل</th><th>نقش</th><th>وضعیت</th><th>اقدامات</th></tr></thead>
  <tbody>
  @foreach ($users as $u)
    <tr>
      <td><span class="adm-clip" title="{{ $u->name }}">{{ $u->name }}</span></td>
      <td dir="ltr">{{ $u->email }}</td>
      <td>{{ $u->role->name }}</td>
      <td>{{ $u->is_active ? 'فعال' : 'غیرفعال' }}</td>
      <td>@include('admin.partials.row-actions', ['edit' => route('admin.users.edit', $u), 'duplicate' => null, 'delete' => null])</td>
    </tr>
  @endforeach
  </tbody>
</table>
{{ $users->links() }}
@endsection
