<?php

namespace Tests\Feature;

use App\Models\{Category, Module, ModuleView};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** Panel: module form (type, collection, leaf-category filter, view), trash on delete. */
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
        $c = $this->collection();
        $root = Category::create(['collection_id' => $c->id, 'title' => 'Root', 'name' => 'root']);
        $leaf = Category::create(['collection_id' => $c->id, 'parent_id' => $root->id, 'title' => 'Leaf', 'name' => 'leaf']);

        $this->post('/admin/modules', ['type_key' => 'records', 'title' => 'News', 'collection_id' => $c->id, 'categories' => [$root->id]])->assertSessionHasErrors('categories');
        $this->post('/admin/modules', ['type_key' => 'records', 'title' => 'News', 'collection_id' => $c->id, 'categories' => [$leaf->id], 'record_limit' => 5, 'is_enabled' => 1])->assertRedirect();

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

    public function test_categories_of_another_collection_are_refused_but_shared_ones_pass(): void
    {
        $news = $this->collection('news');
        $other = $this->collection('products');
        $foreign = Category::create(['collection_id' => $other->id, 'title' => 'Foreign', 'name' => 'f']);
        $shared = Category::create(['title' => 'Shared', 'name' => 's']);

        $this->post('/admin/modules', ['type_key' => 'records', 'collection_id' => $news->id, 'categories' => [$foreign->id]])->assertSessionHasErrors('categories');
        $this->post('/admin/modules', ['type_key' => 'records', 'collection_id' => $news->id, 'categories' => [$shared->id]])->assertSessionHasNoErrors();
    }

    public function test_the_chosen_views_settings_order_and_icons_are_validated_and_saved(): void
    {
        $schema = json_encode([['key' => 'columns', 'label' => 'Columns', 'type' => 'number', 'default' => 3], ['key' => 'dark', 'label' => 'Dark', 'type' => 'bool'], ['key' => 'size', 'label' => 'Size', 'type' => 'select', 'options' => ['s', 'm']]]);
        $this->post('/admin/views', ['title' => 'Grid', 'name' => 'grid', 'html' => 'x', 'settings_schema' => $schema])->assertRedirect();
        $view = ModuleView::where('name', 'grid')->firstOrFail();
        $this->post('/admin/views', ['title' => 'Bad', 'name' => 'bad', 'html' => 'x', 'settings_schema' => '[{"key":"order","label":"x","type":"text"}]'])->assertSessionHasErrors('settings_schema');

        $this->post('/admin/modules', ['type_key' => 'records', 'view_id' => $view->id, 'settings' => ['columns' => 'abc']])->assertSessionHasErrors('settings.columns');
        $this->withoutExceptionHandling();
        $this->post('/admin/modules', ['type_key' => 'records', 'view_id' => $view->id, 'order' => 'date_desc', 'settings' => ['columns' => '4', 'dark' => 1, 'size' => 'm'], 'icons' => "fa-home\n/img/x.svg|off"])->assertSessionHasNoErrors();

        $m = Module::firstOrFail();
        $this->assertEquals(['columns' => '4', 'dark' => true, 'size' => 'm', 'order' => 'date_desc'], $m->settings);
        $this->assertSame([['icon' => 'fa-home', 'enabled' => true], ['icon' => '/img/x.svg', 'enabled' => false]], $m->icons);
        $this->get("/admin/modules/{$m->id}/edit")->assertSee('data-view-fields="'.$view->id.'"', false);
        $this->post('/admin/modules', ['type_key' => 'records', 'icons' => 'javascript:alert(1)'])->assertSessionHasErrors('icons');
    }
}
