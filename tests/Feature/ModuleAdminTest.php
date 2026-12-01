<?php

namespace Tests\Feature;

use App\Models\{Category, Module, ModuleView};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** Panel: module form (type, leaf categories, the four views, archive), trash on delete. */
class ModuleAdminTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site();
        $this->actingAs($this->user('superadmin'));
    }

    public function test_a_module_is_created_with_leaf_categories_and_its_type_cannot_change(): void
    {
        $root = Category::create(['title' => 'Root', 'name' => 'root']);
        $leaf = Category::create(['parent_id' => $root->id, 'title' => 'Leaf', 'name' => 'leaf']);

        $this->post('/admin/modules', ['type_key' => 'records', 'title' => 'News', 'categories' => [$root->id]])->assertSessionHasErrors('categories');
        $this->post('/admin/modules', ['type_key' => 'records', 'title' => 'News', 'categories' => [$leaf->id], 'record_limit' => 5, 'is_enabled' => 1])->assertRedirect();

        $m = Module::firstOrFail();
        $this->assertSame([$leaf->id], $m->categories()->pluck('categories.id')->all());
        $this->assertTrue($m->is_enabled);
        $this->assertFalse($m->show_title);
        $this->put("/admin/modules/{$m->id}", ['type_key' => 'contact'])->assertSessionHasErrors('type_key');
        $this->get("/admin/modules/{$m->id}/edit")->assertSee("[{MODULE_{$m->id}}]", false);
    }

    public function test_deleting_a_module_moves_it_to_the_trash(): void
    {
        $m = $this->module('Gone');
        $this->delete("/admin/modules/{$m->id}")->assertRedirect('/admin/modules');
        $this->assertNotNull(Module::onlyTrashed()->find($m->id));
        $this->get('/admin/trash')->assertSee('Gone');
    }

    public function test_a_module_may_use_any_leaf_category(): void
    {
        $leaf = Category::create(['title' => 'News', 'name' => 'news']);

        $this->post('/admin/modules', ['type_key' => 'records', 'categories' => [$leaf->id]])->assertSessionHasNoErrors();
        $this->assertSame([$leaf->id], Module::firstOrFail()->categories()->pluck('categories.id')->all());
    }

    public function test_the_chosen_views_settings_order_and_icons_are_validated_and_saved(): void
    {
        $schema = json_encode([['key' => 'columns', 'label' => 'Columns', 'type' => 'number', 'default' => 3], ['key' => 'dark', 'label' => 'Dark', 'type' => 'bool'], ['key' => 'size', 'label' => 'Size', 'type' => 'select', 'options' => ['s', 'm']]]);
        $this->post('/admin/views', ['title' => 'Grid', 'name' => 'grid', 'kind' => 'list', 'html' => 'x', 'settings_schema' => $schema])->assertRedirect();
        $view = ModuleView::where('name', 'grid')->firstOrFail();
        $this->post('/admin/views', ['title' => 'Bad', 'name' => 'bad', 'kind' => 'list', 'html' => 'x', 'settings_schema' => '[{"key":"order","label":"x","type":"text"}]'])->assertSessionHasErrors('settings_schema');

        $this->post('/admin/modules', ['type_key' => 'records', 'view_id' => $view->id, 'settings' => ['columns' => 'abc']])->assertSessionHasErrors('settings.columns');
        $this->post('/admin/modules', ['type_key' => 'records', 'view_id' => $view->id, 'order' => 'date_desc', 'settings' => ['columns' => '4', 'dark' => 1, 'size' => 'm'], 'icons' => "fa-home\n/img/x.svg|off"])->assertSessionHasNoErrors();

        $m = Module::firstOrFail();
        $this->assertEquals(['columns' => '4', 'dark' => true, 'size' => 'm', 'order' => 'date_desc'], $m->settings);
        $this->assertSame([['icon' => 'fa-home', 'enabled' => true], ['icon' => '/img/x.svg', 'enabled' => false]], $m->icons);
        $this->get("/admin/modules/{$m->id}/edit")->assertSee('data-view-fields="'.$view->id.'"', false);
        $this->post('/admin/modules', ['type_key' => 'records', 'icons' => 'javascript:alert(1)'])->assertSessionHasErrors('icons');
    }

    public function test_each_view_slot_takes_only_a_view_of_its_kind_and_the_archive_settings_are_validated(): void
    {
        $leaf = Category::create(['title' => 'News', 'name' => 'news']);
        $views = collect(['list', 'content', 'archive', 'print'])->mapWithKeys(fn ($k) => [$k => ModuleView::create(['title' => $k, 'name' => $k, 'kind' => $k, 'html' => 'x'])->id]);
        $base = ['type_key' => 'records', 'categories' => [$leaf->id]];

        $this->post('/admin/modules', $base + ['view_id' => $views['content']])->assertSessionHasErrors('view_id');
        $this->post('/admin/modules', $base + ['archive_view_id' => $views['list']])->assertSessionHasErrors('archive_view_id');
        $this->post('/admin/modules', $base + ['archive_per_page' => 101])->assertSessionHasErrors('archive_per_page');
        $this->post('/admin/modules', $base + ['archive_mode' => 'infinite'])->assertSessionHasErrors('archive_mode');

        $this->post('/admin/modules', $base + ['view_id' => $views['list'], 'content_view_id' => $views['content'], 'archive_view_id' => $views['archive'], 'print_view_id' => $views['print'], 'archive_enabled' => 1, 'archive_mode' => 'lazy', 'archive_per_page' => 12])->assertSessionHasNoErrors();
        $m = Module::firstOrFail();
        $this->assertSame([$views['content'], $views['archive'], $views['print'], true, 'lazy', 12], [$m->content_view_id, $m->archive_view_id, $m->print_view_id, $m->archive_enabled, $m->archive_mode, $m->archive_per_page]);

        $this->get("/admin/modules/{$m->id}/edit")->assertOk()->assertSee('[{ARCHIVE}]', false);
        foreach (['list', 'content', 'archive', 'print'] as $kind) {
            $this->get("/admin/modules/{$m->id}/preview?kind={$kind}")->assertOk();
        }
        $this->get("/admin/modules/{$m->id}/preview?kind=nope")->assertNotFound();
    }
}
