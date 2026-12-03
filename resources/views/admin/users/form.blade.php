{{--
    Create / edit a user. On edit a blank password keeps the old one. No delete: deactivate instead.

    Called by : App\Http\Controllers\Admin\UserAdminController::create()/edit()
    Extends   : admin.layout.  Data: user, roles (only those the signed-in user may assign).
    Posts to  : admin.users.store / .update.
--}}
@extends('admin.layout')
@section('title', $user->exists ? 'ویرایش کاربر: '.$user->name : 'کاربر جدید')
@section('aside')
@include('admin.partials.siblings', ['title' => 'کاربران', 'items' => $siblings, 'current' => $user->id, 'create' => route('admin.users.create')])
@endsection
@section('content')
@include('admin.partials.toolbar', ['form' => 'user-form', 'back' => route('admin.users')])
<div class="adm-card" data-tabs>
<form method="post" id="user-form" action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}" class="adm-form adm-form-wide" autocomplete="off">
  @csrf @if ($user->exists) @method('PUT') @endif
  <div class="adm-form" data-tab="اطلاعات" data-tab-icon="user">
    <label class="adm-field">نام<input name="name" value="{{ old('name', $user->name) }}" required maxlength="255">@error('name')<span class="adm-error">{{ $message }}</span>@enderror</label>
    <label class="adm-field">ایمیل<input type="email" name="email" value="{{ old('email', $user->email) }}" required maxlength="255" dir="ltr">@error('email')<span class="adm-error">{{ $message }}</span>@enderror</label>
    <label class="adm-field">نقش<select name="role_id" required>@foreach ($roles as $r)<option value="{{ $r->id }}" @selected((int) old('role_id', $user->role_id) === $r->id)>{{ $r->name }}</option>@endforeach</select>@error('role_id')<span class="adm-error">{{ $message }}</span>@enderror</label>
    <label class="adm-check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active))> فعال</label>
  </div>
  <div class="adm-form" data-tab="گذرواژه" data-tab-icon="lock">
    <label class="adm-field">گذرواژه (حداقل ۱۲ نویسه){{ $user->exists ? ' — خالی = بدون تغییر' : '' }}
      <span class="adm-reveal"><input id="user-password" type="password" name="password" minlength="12" maxlength="200" dir="ltr" autocomplete="new-password" @required(! $user->exists)><button type="button" class="adm-iconbtn" data-reveal="user-password" aria-label="نمایش گذرواژه" aria-pressed="false"><x-admin.icon name="eye" /></button></span>
      @error('password')<span class="adm-error">{{ $message }}</span>@enderror</label>
  </div>
  @include('admin.partials.form-foot', ['back' => route('admin.users')])
</form>
</div>
@endsection
