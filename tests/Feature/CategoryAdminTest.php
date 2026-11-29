<?php

namespace Tests\Feature;

use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** Panel: category tree form; deletion refused while used or while it has children. */
class CategoryAdminTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    public function test_a_child_follows_its_parent_scope_and_a_used_or_parent_category_cannot_be_deleted(): void
    {
        $this->site();
        $this->actingAs($this->user('superadmin'));
        $c = $this->collection();

        $this->post('/admin/categories', ['title' => 'Root', 'name' => 'root', 'language' => 'fa', 'collection_id' => $c->id])->assertRedirect();
        $root = Category::firstOrFail();
        $this->post('/admin/categories', ['title' => 'Leaf', 'name' => 'leaf', 'language' => 'fa', 'parent_id' => $root->id])->assertRedirect();
        $leaf = Category::where('name', 'leaf')->firstOrFail();
        $this->assertSame($c->id, $leaf->collection_id);

        $this->put("/admin/categories/{$root->id}", ['title' => 'Root', 'name' => 'root', 'language' => 'fa', 'parent_id' => $leaf->id])->assertSessionHasErrors('parent_id');
        $this->delete("/admin/categories/{$root->id}")->assertSessionHasErrors('delete');

        $this->module('M')->syncCategories([$leaf->id]);
        $this->delete("/admin/categories/{$leaf->id}")->assertSessionHasErrors('delete');
        $this->get('/admin/categories')->assertSee('Leaf');
    }
}
