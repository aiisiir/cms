<?php

namespace App\Http\Controllers\Admin;

use App\Admin\ListFilter;
use App\Admin\Siblings;
use App\Http\Controllers\Controller;
use App\Models\{Role, User};
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Validation\{Rule, ValidationException};
use Illuminate\View\View;

/**
 * Panel accounts. Permission users.manage. A user is deactivated, never deleted (the audit log points at them).
 * Guards against privilege escalation: only a super admin may give the super-admin role or touch a super admin,
 * and the last active super admin can be neither demoted nor deactivated (nobody could log in to fix it).
 * Renders: resources/views/admin/users/{index,form}.blade.php.
 */
class UserAdminController extends Controller
{
    public function index(Request $request): View
    {
        $query = ListFilter::apply(User::query()->with('role'), $request, ['name', 'email'], ['role_id' => Role::pluck('id')->map(fn ($id) => (string) $id)->all(), 'is_active' => ['0', '1']], ['id', 'name', 'last_login_at']);

        return view('admin.users.index', ['users' => $query->paginate(30)->withQueryString(), 'roles' => Role::pluck('name', 'id')]);
    }

    public function create(): View
    {
        return $this->form(new User(['is_active' => true]));
    }

    public function store(Request $request): RedirectResponse
    {
        return redirect()->route('admin.users.edit', $this->save($request, new User))->with('status', 'کاربر ساخته شد.');
    }

    public function edit(User $user): View
    {
        $this->authorizeTarget($user);

        return $this->form($user);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorizeTarget($user);
        $this->save($request, $user);

        return back()->with('status', 'ذخیره شد.');
    }

    private function form(User $user): View
    {
        return view('admin.users.form', [
            'siblings' => Siblings::users(),'user' => $user, 'roles' => $this->assignableRoles()]);
    }

    /** Roles the signed-in user may hand out. */
    private function assignableRoles()
    {
        return Role::query()->when(! Auth::user()->isSuperAdmin(), fn ($q) => $q->where('key', '!=', Role::SUPER_ADMIN))->orderBy('name')->get();
    }

    private function authorizeTarget(User $user): void
    {
        abort_if($user->role->isSuperAdmin() && ! Auth::user()->isSuperAdmin(), 403);
    }

    private function save(Request $request, User $user): User
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => [$user->exists ? 'nullable' : 'required', 'string', 'min:12', 'max:200'],
            'role_id' => ['required', Rule::in($this->assignableRoles()->pluck('id')->all())],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $data['is_active'] = $request->boolean('is_active');
        empty($data['password']) && $data = collect($data)->except('password')->all(); // blank on edit = keep the old password

        return DB::transaction(function () use ($data, $user): User {
            if ($user->exists && $user->is_active && $user->role->isSuperAdmin()) {
                $stays = $data['is_active'] && Role::whereKey($data['role_id'])->value('key') === Role::SUPER_ADMIN;
                $others = User::where('id', '!=', $user->id)->where('is_active', true)->whereHas('role', fn ($q) => $q->where('key', Role::SUPER_ADMIN))->lockForUpdate()->count();
                if (! $stays && $others === 0) {
                    throw ValidationException::withMessages(['role_id' => 'آخرین مدیر ارشد فعال را نمی‌توان تنزل داد یا غیرفعال کرد.']);
                }
            }

            return tap($user->fill($data))->save();
        });
    }
}
