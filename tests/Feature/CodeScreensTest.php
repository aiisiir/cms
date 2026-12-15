<?php

namespace Tests\Feature;

use App\Models\{ErrorLog, ModuleView, Page, Template};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** Super-admin screens: templates, views, error log. */
class CodeScreensTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site();
    }

    public function test_only_the_super_admin_reaches_the_code_screens(): void
    {
        $this->actingAs($this->user('editor'));

        foreach (['templates', 'views', 'errors'] as $screen) {
            $this->get("/admin/{$screen}")->assertForbidden();
        }
    }

    public function test_a_template_is_created_searched_by_its_markup_and_refused_deletion_while_used(): void
    {
        $this->actingAs($this->user('superadmin'));
        $this->post('/admin/templates', ['title' => 'Main', 'name' => 'main', 'mode' => 'body', 'html' => '<b id="needle">[{PART_hero}]</b>', 'head_items' => [
            ['tag' => 'link', 'attrs' => 'rel=stylesheet href=https://x.test/a.css', 'text' => '', 'enabled' => 1],
            ['tag' => 'script', 'attrs' => 'src=/a.js defer', 'text' => '', 'enabled' => 1],
            ['tag' => 'style', 'attrs' => '', 'text' => 'p{color:red}', 'enabled' => 1],
            ['tag' => '', 'attrs' => '', 'text' => ''],
        ]])->assertRedirect();
        $t = Template::firstOrFail();

        $this->assertSame(['hero'], $t->parts);
        $this->assertSame([['tag' => 'link', 'attrs' => ['rel' => 'stylesheet', 'href' => 'https://x.test/a.css']], ['tag' => 'script', 'attrs' => ['src' => '/a.js', 'defer' => true]], ['tag' => 'style', 'text' => 'p{color:red}']], $t->head_items);
        $this->get('/admin/templates?q=needle')->assertSee('Main');
        $this->get('/admin/templates?q=zzz')->assertDontSee('Main');

        $this->get("/admin/templates/{$t->id}/edit")->assertSee('https://x.test/a.css');
        $this->put("/admin/templates/{$t->id}", ['title' => 'Main', 'name' => 'main', 'mode' => 'body', 'html' => 'x', 'head_items' => [['tag' => 'script', 'attrs' => 'src=javascript:alert(1)', 'text' => '']]])->assertSessionHasErrors('head_items');

        $this->page('home', ['template_id' => $t->id]);
        $this->delete("/admin/templates/{$t->id}")->assertSessionHasErrors('delete');
        $this->assertNotNull($t->fresh());
    }

    public function test_a_preset_view_cannot_be_edited_but_can_be_duplicated(): void
    {
        $this->actingAs($this->user('superadmin'));
        $v = ModuleView::create(['title' => 'Preset', 'name' => 'preset', 'html' => '<p>x</p>', 'is_preset' => true]);

        $this->put("/admin/views/{$v->id}", ['title' => 'Changed', 'name' => 'preset', 'html' => 'y'])->assertSessionHasErrors('preset');
        $this->delete("/admin/views/{$v->id}")->assertSessionHasErrors('delete');
        $this->post("/admin/views/{$v->id}/duplicate")->assertRedirect();
        $this->assertSame(2, ModuleView::count());
        $this->assertFalse(ModuleView::where('name', 'preset-copy')->firstOrFail()->is_preset);
    }

    public function test_a_view_previews_with_a_module_and_the_error_log_finds_by_code(): void
    {
        $this->actingAs($this->user('superadmin'));
        $v = ModuleView::create(['title' => 'V', 'name' => 'v', 'html' => '<p class="hello">{{module_title}}</p>']);
        $m = $this->module('My block', ['view_id' => $v->id]);
        $this->get("/admin/views/{$v->id}/preview?module={$m->id}")->assertOk()->assertSee('hello');

        ErrorLog::create(['code' => 'E-ABCD1234', 'class' => 'RuntimeException', 'message' => 'boom', 'path' => '/fa/x']);
        $this->get('/admin/errors?q=ABCD1234')->assertSee('E-ABCD1234');
        $this->get('/admin/errors/'.ErrorLog::first()->id)->assertSee('boom');
    }

    public function test_only_the_super_admin_writes_page_level_code_and_an_editor_cannot_erase_it(): void
    {
        $page = Page::create(['name' => 'p', 'slug' => 'p', 'language' => 'fa', 'status' => 'published', 'head_items' => [['tag' => 'style', 'text' => 'a{b:c}']]]);
        $form = ['name' => 'p', 'language' => 'fa', 'slug' => 'p', 'status' => 'published'];
        $meta = ['tag' => 'meta', 'attrs' => 'name=robots content=index', 'text' => '', 'enabled' => 1];

        $editor = $this->user('editor');
        $editor->role->permissions()->create(['permission' => 'pages.manage']);
        $this->actingAs($editor)->put("/admin/pages/{$page->id}", $form + ['head_items' => [['tag' => 'script', 'attrs' => '', 'text' => 'var z=1', 'enabled' => 1]]])->assertSessionHasErrors('head_items');
        $this->put("/admin/pages/{$page->id}", $form + ['head_items' => [$meta]])->assertSessionHasNoErrors();
        $this->assertSame(['meta', 'style'], array_column($page->fresh()->head_items, 'tag'), 'the existing style survives an editor save');

        $this->actingAs($this->user('superadmin'))->put("/admin/pages/{$page->id}", $form + ['head_items' => [['tag' => 'script', 'attrs' => '', 'text' => 'var z=1', 'enabled' => 1]]])->assertSessionHasNoErrors();
        $this->assertSame([['tag' => 'script', 'text' => 'var z=1']], $page->fresh()->head_items);
    }
}
