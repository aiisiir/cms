{{--
    Create / edit a user. On edit a blank password keeps the old one. No delete: deactivate instead.

    Called by : App\Http\Controllers\Admin\UserAdminController::create()/edit()
    Extends   : admin.layout.  Data: user, roles (only those the signed-in user may assign).
    Posts to  : admin.users.store / .update.
--}}
@extends('admin.layout')
@section('title', $user->exists ? 'ویرایش کاربر: '.$user->name : 'کاربر جدید')
@section('content')
@if (session('status'))<p class="adm-ok" role="status">{{ session('status') }}</p>@endif
<form method="post" action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}" class="adm-card adm-form" autocomplete="off">
  @csrf @if ($user->exists) @method('PUT') @endif
  <label class="adm-field">نام<input name="name" value="{{ old('name', $user->name) }}" required maxlength="255">@error('name')<span class="adm-error">{{ $message }}</span>@enderror</label>
  <label class="adm-field">ایمیل<input type="email" name="email" value="{{ old('email', $user->email) }}" required maxlength="255" dir="ltr">@error('email')<span class="adm-error">{{ $message }}</span>@enderror</label>
  <label class="adm-field">گذرواژه (حداقل ۱۲ نویسه){{ $user->exists ? ' — خالی = بدون تغییر' : '' }}<input type="password" name="password" minlength="12" maxlength="200" dir="ltr" autocomplete="new-password" @required(! $user->exists)>@error('password')<span class="adm-error">{{ $message }}</span>@enderror</label>
  <label class="adm-field">نقش<select name="role_id" required>@foreach ($roles as $r)<option value="{{ $r->id }}" @selected((int) old('role_id', $user->role_id) === $r->id)>{{ $r->name }}</option>@endforeach</select>@error('role_id')<span class="adm-error">{{ $message }}</span>@enderror</label>
  <label><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active))> فعال</label>
  <div class="adm-actions"><button type="submit" class="adm-btn">ذخیره</button> <a href="{{ route('admin.users') }}">بازگشت</a></div>
</form>
@endsection
