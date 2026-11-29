<?php

namespace Tests\Feature;

use App\Models\{Category, Module};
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
}
