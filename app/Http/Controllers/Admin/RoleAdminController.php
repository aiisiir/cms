<?php

namespace App\Http\Controllers\Admin;

use App\Auth\Permission;
use App\Admin\Siblings;
use App\Http\Controllers\Controller;
use App\Models\{Role, User};
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Roles = named sets of permissions. Super admin only (roles.manage). Code-writing powers are not offered
 * (Permission::assignable). The system role (super admin) cannot be edited or deleted; a role with users cannot be deleted.
 * Renders: resources/views/admin/roles/{index,form}.blade.php.
 */
class RoleAdminController extends Controller
{
    public function index(): View
    {
        return view('admin.roles.index', ['roles' => Role::query()->withCount('users')->orderBy('name')->get()]);
    }

    public function create(): View
    {
        return $this->form(new Role);
    }

    public function store(Request $request): RedirectResponse
    {
        return redirect()->route('admin.roles.edit', $this->save($request, new Role))->with('status', 'نقش ساخته شد.');
    }

    public function edit(Role $role): View
    {
        return $this->form($role);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        abort_if($role->is_system, 403);
        $this->save($request, $role);

        return back()->with('status', 'ذخیره شد.');
    }

    public function destroy(Role $role): RedirectResponse
    {
        abort_if($role->is_system, 403);
        $count = User::where('role_id', $role->id)->count();
        if ($count > 0) {
            return back()->withErrors(['delete' => "حذف نمی‌شود: {$count} کاربر این نقش را دارند."]);
        }
        $role->delete();

        return redirect()->route('admin.roles')->with('status', 'نقش حذف شد.');
    }

    private function form(Role $role): View
    {
        return view('admin.roles.form', [
            'siblings' => Siblings::roles(),'role' => $role, 'permissions' => Permission::assignable(), 'granted' => $role->exists ? $role->permissions->pluck('permission')->all() : []]);
    }

    private function save(Request $request, Role $role): Role
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'key' => [$role->exists ? 'prohibited' : 'required', 'string', 'max:60', 'regex:/^[a-z0-9_]+$/', Rule::unique('roles', 'key')],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => [Rule::in(Permission::assignable())],
        ]);

        return DB::transaction(function () use ($data, $role): Role {
            $role->fill(collect($data)->only(['name', 'key'])->all())->save();
            $role->syncPermissions($data['permissions'] ?? []);

            return $role;
        });
    }
}
