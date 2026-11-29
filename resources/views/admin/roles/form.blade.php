{{--
    Create / edit a role: a name and the permissions it grants. The system role is shown read-only.
    Template/view/role/diagnostics powers are not listed: they belong to the super admin only.

    Called by : App\Http\Controllers\Admin\RoleAdminController::create()/edit()
    Extends   : admin.layout.  Data: role, permissions (assignable keys), granted (keys the role has).
    Posts to  : admin.roles.store / .update / .destroy.
--}}
@extends('admin.layout')
@section('title', $role->exists ? 'ویرایش نقش: '.$role->name : 'نقش جدید')
@section('content')
@if (session('status'))<p class="adm-ok" role="status">{{ session('status') }}</p>@endif
@if ($role->is_system)<p>نقش سیستمی همهٔ دسترسی‌ها را دارد و ویرایش یا حذف نمی‌شود.</p>@endif
<form method="post" action="{{ $role->exists ? route('admin.roles.update', $role) : route('admin.roles.store') }}" class="adm-card adm-form">
  @csrf @if ($role->exists) @method('PUT') @endif
  <fieldset @disabled($role->is_system) class="adm-form">
    <label class="adm-field">نام<input name="name" value="{{ old('name', $role->name) }}" required maxlength="80">@error('name')<span class="adm-error">{{ $message }}</span>@enderror</label>
    @unless ($role->exists)<label class="adm-field">کلید (انگلیسی)<input name="key" value="{{ old('key') }}" required maxlength="60" dir="ltr">@error('key')<span class="adm-error">{{ $message }}</span>@enderror</label>@endunless
    <fieldset class="adm-picker"><legend>دسترسی‌ها</legend>
      @foreach ($permissions as $p)<label><input type="checkbox" name="permissions[]" value="{{ $p }}" @checked(in_array($p, old('permissions', $granted), true))> <bdi dir="ltr">{{ $p }}</bdi></label>@endforeach
    </fieldset>
  </fieldset>
  @unless ($role->is_system)<div class="adm-actions"><button type="submit" class="adm-btn">ذخیره</button> <a href="{{ route('admin.roles') }}">بازگشت</a></div>@endunless
</form>
@if ($role->exists && ! $role->is_system)
<details class="adm-card">
  <summary>حذف نقش</summary>
  @error('delete')<p class="adm-error" role="alert">{{ $message }}</p>@enderror
  <form method="post" action="{{ route('admin.roles.destroy', $role) }}">@csrf @method('DELETE')<button type="submit" class="adm-btn adm-btn-danger">حذف</button></form>
</details>
@endif
@endsection
