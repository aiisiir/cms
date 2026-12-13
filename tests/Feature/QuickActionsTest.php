<?php

namespace Tests\Feature;

use App\Models\{Category, Module, Record, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** Row delete buttons, the embedded quick-create screens, "remember me", the first view of a new module. */
class QuickActionsTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    public function test_list_rows_carry_a_confirmed_delete_button_that_keeps_the_controllers_rules(): void
    {
        $this->site();
        $this->actingAs($this->user('superadmin'));
        $leaf = Category::create(['title' => 'Leaf', 'name' => 'leaf']);
        $m = $this->module('Used');
        $m->syncCategories([$leaf->id]);
        Record::create(['type' => 'news', 'name' => 'Story', 'title' => 'Story', 'status' => 'published']);

        $this->get('/admin/categories')->assertSee('data-confirm', false)->assertSee(route('admin.categories.destroy', $leaf), false);
        $this->get('/admin/records/news')->assertSee('data-confirm', false);
        $this->delete("/admin/categories/{$leaf->id}")->assertSessionHasErrors('delete'); // still in use
        $this->get('/admin/roles')->assertOk();
        $this->get('/admin/media')->assertOk();
    }

    public function test_an_embedded_save_stays_embedded_and_a_category_made_there_opens_its_edit_form(): void
    {
        $this->site();
        $this->actingAs($this->user('superadmin'));

        $res = $this->post('/admin/categories?embed=1', ['title' => 'Quick', 'name' => 'quick', 'language' => 'fa']);
        $c = Category::where('name', 'quick')->firstOrFail();

        $res->assertRedirect(route('admin.categories.edit', $c).'?embed=1');
        $this->get("/admin/categories/{$c->id}/edit?embed=1")->assertOk()->assertSee('adm-embed', false);
    }

    public function test_sign_in_can_be_remembered_and_the_form_offers_it(): void
    {
        $this->site();
        $user = $this->user('superadmin');

        $this->get('/admin/login')->assertSee('name="remember"', false)->assertSee('data-reveal', false);
        $res = $this->post('/admin/login', ['email' => $user->email, 'password' => 'secret-pass-123', 'remember' => 1]);

        $this->assertTrue(collect($res->headers->getCookies())->contains(fn ($c) => str_starts_with($c->getName(), 'remember_web_')));
    }

    public function test_a_module_made_on_the_layout_screen_starts_with_the_parameters_view(): void
    {
        $this->site();
        $this->actingAs($this->user('superadmin'));
        $page = $this->page('home', ['template_id' => $this->template()->id]);

        $this->post("/admin/pages/{$page->id}/layout", ['mode' => 'new', 'part_key' => 'hero', 'type_key' => 'news'])->assertSessionHasNoErrors();

        $this->assertTrue(Module::firstOrFail()->settings['inspect']);
    }

    public function test_a_module_without_a_view_shows_the_parameters_view_while_the_default_is_on(): void
    {
        $this->site();
        config(['cms.inspect_default' => true]);
        $page = $this->page('home', ['status' => 'published', 'template_id' => $this->template('<main>[{PART_a}]</main>')->id]);
        $this->place($page, $this->module('Plain'), 'a');

        $this->get('/fa/home')->assertOk()->assertSee('مشاهدهٔ پارامترهای ماژول');
    }
}
