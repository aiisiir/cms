<?php

namespace Tests\Feature;

use App\Models\{AuditEvent, Page};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** Panel sign-in, guards and the first two screens. */
class AdminPanelTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    private function admin(): \App\Models\User
    {
        $this->site();
        $role = \App\Models\Role::create(['key' => 'superadmin', 'name' => 'Super admin']);

        return \App\Models\User::create(['name' => 'Ali', 'email' => 'ali@example.test', 'password' => 'secret-pass-123', 'role_id' => $role->id, 'is_active' => true]);
    }

    public function test_guests_are_sent_to_the_login_and_the_panel_is_not_indexable(): void
    {
        $this->site();
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertOk()->assertSee('noindex', false);
    }

    public function test_signing_in_works_records_the_event_and_signing_out_ends_the_session(): void
    {
        $user = $this->admin();

        $this->post('/admin/login', ['email' => 'ali@example.test', 'password' => 'secret-pass-123'])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertTrue(AuditEvent::where('action', 'user.login')->exists());
        $this->get('/admin')->assertOk()->assertSee('پیشخوان');

        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    public function test_every_failure_gives_the_same_message(): void
    {
        $user = $this->admin();
        $user->update(['is_active' => false]);
        $same = 'ایمیل یا گذرواژه درست نیست.';

        foreach ([['ali@example.test', 'secret-pass-123'], ['ali@example.test', 'wrong'], ['nobody@example.test', 'x']] as [$email, $password]) {
            $this->post('/admin/login', compact('email', 'password'))->assertSessionHasErrors(['email' => $same]);
            $this->assertGuest();
        }
    }

    public function test_sign_in_attempts_are_limited(): void
    {
        $this->admin();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/login', ['email' => 'ali@example.test', 'password' => 'wrong'])->assertStatus(302);
        }

        $this->post('/admin/login', ['email' => 'ali@example.test', 'password' => 'secret-pass-123'])->assertStatus(429);
    }

    public function test_the_page_list_shows_the_tree_and_needs_the_permission(): void
    {
        $this->admin();
        $home = $this->page('start', ['title' => 'Start', 'is_home' => true]);
        $this->page('about', ['title' => 'About us', 'parent_id' => $home->id]);
        $editor = $this->user('editor'); // a role without pages.manage

        $this->actingAs($editor)->get('/admin/pages')->assertForbidden();

        $super = \App\Models\User::where('email', 'ali@example.test')->first();
        $this->actingAs($super)->get('/admin/pages')->assertOk()->assertSeeInOrder(['Start', 'About us'])->assertSee('صفحهٔ اصلی');
    }
}
