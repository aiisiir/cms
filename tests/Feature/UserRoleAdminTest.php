<?php

namespace Tests\Feature;

use App\Models\{Role, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** Panel: users and roles, including the privilege-escalation guards. */
class UserRoleAdminTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    public function test_a_super_admin_creates_a_role_and_a_user_with_it(): void
    {
        $this->actingAs($this->user('superadmin'));
        $this->post('/admin/roles', ['name' => 'Editor', 'key' => 'editor2', 'permissions' => ['pages.manage', 'records.manage']])->assertRedirect();
        $role = Role::where('key', 'editor2')->firstOrFail();
        $this->assertEqualsCanonicalizing(['pages.manage', 'records.manage'], $role->permissions->pluck('permission')->all());

        $this->post('/admin/roles', ['name' => 'Bad', 'key' => 'bad', 'permissions' => ['templates.manage']])->assertSessionHasErrors('permissions.0');

        $this->post('/admin/users', ['name' => 'Sara', 'email' => 's@example.test', 'password' => 'long-enough-pass', 'role_id' => $role->id, 'is_active' => 1])->assertRedirect();
        $this->assertTrue(User::where('email', 's@example.test')->firstOrFail()->hasPermission('pages.manage'));
        $this->delete("/admin/roles/{$role->id}")->assertSessionHasErrors('delete');
    }

    public function test_a_user_manager_cannot_hand_out_or_touch_the_super_admin_role(): void
    {
        $role = Role::create(['key' => 'um', 'name' => 'UM']);
        $role->syncPermissions(['users.manage']);
        $this->actingAs(User::create(['name' => 'UM', 'email' => 'um@example.test', 'password' => 'long-enough-pass', 'role_id' => $role->id, 'is_active' => true]));
        $super = $this->user('superadmin');

        $this->get("/admin/users/{$super->id}/edit")->assertForbidden();
        $this->post('/admin/users', ['name' => 'X', 'email' => 'x@example.test', 'password' => 'long-enough-pass', 'role_id' => $super->role_id])->assertSessionHasErrors('role_id');
        $this->get('/admin/roles')->assertForbidden();
    }

    public function test_the_last_active_super_admin_cannot_be_deactivated(): void
    {
        $super = $this->user('superadmin');
        $this->actingAs($super);

        $this->put("/admin/users/{$super->id}", ['name' => 'A', 'email' => 'superadmin@example.test', 'role_id' => $super->role_id])->assertSessionHasErrors('role_id');
        $this->assertTrue($super->fresh()->is_active);
    }

    public function test_a_blank_password_on_edit_keeps_the_old_one(): void
    {
        $super = $this->user('superadmin');
        $this->actingAs($super);
        $old = $super->password;

        $this->put("/admin/users/{$super->id}", ['name' => 'Renamed', 'email' => 'superadmin@example.test', 'role_id' => $super->role_id, 'is_active' => 1, 'password' => ''])->assertSessionHasNoErrors();
        $this->assertSame('Renamed', $super->fresh()->name);
        $this->assertSame($old, $super->fresh()->password);
    }
}
