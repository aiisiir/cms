<?php

namespace Tests\Feature;

use App\Auth\Permission;
use App\Models\{AuditEvent, Role};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    public function test_super_admin_can_everything_and_roles_only_what_they_are_given(): void
    {
        $super = $this->user(Role::SUPER_ADMIN);
        $editor = $this->user('editor');
        $editor->role->syncPermissions([Permission::Pages->value]);

        $this->assertTrue(Gate::forUser($super)->allows(Permission::Templates->value));
        $this->assertTrue(Gate::forUser($editor)->allows(Permission::Pages->value));
        $this->assertFalse(Gate::forUser($editor)->allows(Permission::Users->value));
    }

    public function test_code_writing_powers_cannot_be_granted_to_a_role(): void
    {
        $editor = $this->user('editor');
        $this->expectException(InvalidArgumentException::class);
        $editor->role->syncPermissions([Permission::Templates->value]);
    }

    public function test_inactive_users_have_no_permissions_even_a_super_admin(): void
    {
        $super = $this->user(Role::SUPER_ADMIN, active: false);

        $this->assertFalse($super->hasPermission(Permission::Pages));
        $this->assertFalse($super->isSuperAdmin());
    }

    public function test_sync_removes_revoked_permissions(): void
    {
        $role = $this->user('editor')->role;
        $role->syncPermissions([Permission::Pages->value, Permission::Records->value]);
        $role->syncPermissions([Permission::Records->value]);

        $this->assertSame([Permission::Records->value], $role->permissions()->pluck('permission')->all());
    }

    public function test_changes_are_audited_without_values(): void
    {
        $this->site();
        $p = $this->page('about');
        $p->update(['title' => 'secret title']);

        $this->assertDatabaseHas('audit_events', ['action' => 'page.created', 'subject_id' => $p->id]);
        $event = AuditEvent::where('action', 'page.updated')->firstOrFail();
        $this->assertSame(['title'], $event->meta['changed']);
        $this->assertStringNotContainsString('secret title', json_encode($event->meta));
    }
}
