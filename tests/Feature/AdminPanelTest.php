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

    public function test_the_page_tree_is_in_the_menu_and_needs_the_permission(): void
    {
        $this->admin();
        $home = $this->page('start', ['title' => 'Start', 'is_home' => true]);
        $this->page('about', ['title' => 'About us', 'parent_id' => $home->id]);
        $editor = $this->user('editor'); // a role without pages.manage

        $this->actingAs($editor)->get('/admin')->assertOk()->assertDontSee('درج صفحه');

        $super = \App\Models\User::where('email', 'ali@example.test')->first();
        $this->actingAs($super)->get('/admin')->assertOk()->assertSeeInOrder(['درج صفحه', 'Start', 'About us']);
    }

    public function test_a_page_is_created_edited_nested_and_made_home_from_the_form(): void
    {
        $user = $this->admin();
        $template = $this->template();
        $this->actingAs($user);

        $this->post('/admin/pages', ['name' => 'درباره ما', 'language' => 'fa', 'status' => 'published', 'template_id' => $template->id, 'is_home' => '1', 'content' => '<p>x</p><script>alert(1)</script>'])
            ->assertRedirect();
        $page = Page::firstOrFail();
        $this->assertSame(['درباره-ما', true, $user->id], [$page->slug, $page->is_home, $page->created_by]);
        $this->assertStringNotContainsString('<script', $page->content);

        $this->post('/admin/pages', ['name' => 'Team', 'title' => 'Team page', 'language' => 'fa', 'status' => 'draft', 'parent_id' => $page->id]);
        $team = Page::where('slug', 'team-page')->firstOrFail(); // slug comes from the title, then the name
        $this->assertSame($page->id, $team->parent_id);

        $this->put("/admin/pages/{$team->id}", ['name' => 'Team', 'language' => 'fa', 'status' => 'draft', 'parent_id' => $team->id])->assertSessionHasErrors('parent_id');
        $this->get("/admin/pages/{$team->id}/edit")->assertOk()->assertSee('Team');
    }

    public function test_the_form_rejects_a_taken_slug_and_publishes_without_a_template_on_the_raw_layout(): void
    {
        $user = $this->admin();
        $this->page('about');
        $this->actingAs($user)->post('/admin/pages', ['name' => 'x', 'slug' => 'about', 'language' => 'fa', 'status' => 'draft'])->assertSessionHasErrors('slug');
        $this->post('/admin/pages', ['title' => 'no name', 'language' => 'fa', 'status' => 'draft'])->assertSessionHasErrors('name');

        $this->post('/admin/pages', ['name' => 'Raw', 'language' => 'fa', 'status' => 'published', 'content' => '<p>hi</p>'])->assertSessionHasNoErrors();
        $this->get('/fa/raw')->assertOk()->assertSee('<title>Raw</title>', false)->assertSee('<p>hi</p>', false)->assertSee('<footer', false);
    }

    public function test_categories_must_be_leaves_and_keywords_are_saved_from_the_form(): void
    {
        $user = $this->admin();
        $root = \App\Models\Category::create(['title' => 'News', 'name' => 'news']);
        $leaf = \App\Models\Category::create(['title' => 'Urgent', 'name' => 'urgent', 'parent_id' => $root->id]);
        $this->actingAs($user);
        $base = ['name' => 'P', 'language' => 'fa', 'status' => 'draft'];

        $this->post('/admin/pages', $base + ['categories' => [$root->id]])->assertSessionHasErrors('categories');
        $this->assertSame(0, Page::count(), 'a failed save leaves nothing behind');

        $this->post('/admin/pages', $base + ['categories' => [$leaf->id], 'keywords' => 'door, window،door'])->assertSessionHasNoErrors();
        $page = Page::firstOrFail();
        $this->assertSame([$leaf->id], $page->categories()->pluck('categories.id')->all());
        $this->assertEqualsCanonicalizing(['door', 'window'], $page->keywords()->pluck('word')->all());
        $this->get("/admin/pages/{$page->id}/edit")->assertOk()->assertSee('news / urgent')->assertDontSee('name="categories[]" value="'.$root->id.'"', false);
    }
}
