{{--
    Create / edit a role: a name and the permissions it grants. The system role is shown read-only.
    Template/view/role/diagnostics powers are not listed: they belong to the super admin only.

    Called by : App\Http\Controllers\Admin\RoleAdminController::create()/edit()
    Extends   : admin.layout.  Data: role, permissions (assignable keys), granted (keys the role has).
    Posts to  : admin.roles.store / .update / .destroy.
--}}
@extends('admin.layout')
@section('title', $role->exists ? 'ویرایش نقش: '.$role->name : 'نقش جدید')
@section('aside')
@include('admin.partials.siblings', ['title' => 'نقش‌ها', 'items' => $siblings, 'current' => $role->id, 'create' => route('admin.roles.create')])
@endsection
@section('content')
@include('admin.partials.toolbar', [
  'form' => 'role-form', 'back' => route('admin.roles'),
  'delete' => $role->exists && ! $role->is_system ? [route('admin.roles.destroy', $role), 'نقش حذف شود؟ اگر کاربری این نقش را دارد حذف نمی‌شود.'] : null,
])
@if ($role->is_system)<p>نقش سیستمی همهٔ دسترسی‌ها را دارد و ویرایش یا حذف نمی‌شود.</p>@endif
<div class="adm-card" data-tabs>
<form method="post" id="role-form" action="{{ $role->exists ? route('admin.roles.update', $role) : route('admin.roles.store') }}" class="adm-form adm-form-wide">
  @csrf @if ($role->exists) @method('PUT') @endif
  <fieldset @disabled($role->is_system) class="adm-form adm-fieldset-plain">
    <div class="adm-form" data-tab="اطلاعات" data-tab-icon="shield-check">
      <label class="adm-field">نام<input name="name" value="{{ old('name', $role->name) }}" required maxlength="80">@error('name')<span class="adm-error">{{ $message }}</span>@enderror</label>
      @unless ($role->exists)<label class="adm-field">کلید (انگلیسی)<input name="key" value="{{ old('key') }}" required maxlength="60" dir="ltr">@error('key')<span class="adm-error">{{ $message }}</span>@enderror</label>@endunless
    </div>
    <div class="adm-form" data-tab="دسترسی‌ها" data-tab-icon="lock">
      <div class="adm-perms">
      @foreach ($permissions as $p)<label class="adm-check"><input type="checkbox" name="permissions[]" value="{{ $p }}" @checked(in_array($p, old('permissions', $granted), true))> <bdi dir="ltr">{{ $p }}</bdi></label>@endforeach
      </div>
    </div>
  </fieldset>
  @unless ($role->is_system)@include('admin.partials.form-foot', ['back' => route('admin.roles')])@endunless
</form>
</div>
@endsection
