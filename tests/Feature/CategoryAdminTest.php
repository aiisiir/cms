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

    public function test_a_category_with_a_parent_or_in_use_cannot_be_deleted(): void
    {
        $this->site();
        $this->actingAs($this->user('superadmin'));

        $this->post('/admin/categories', ['title' => 'Root', 'name' => 'root', 'language' => 'fa'])->assertRedirect();
        $root = Category::firstOrFail();
        $this->post('/admin/categories', ['title' => 'Leaf', 'name' => 'leaf', 'language' => 'fa', 'parent_id' => $root->id])->assertRedirect();
        $leaf = Category::where('name', 'leaf')->firstOrFail();

        $this->put("/admin/categories/{$root->id}", ['title' => 'Root', 'name' => 'root', 'language' => 'fa', 'parent_id' => $leaf->id])->assertSessionHasErrors('parent_id');
        $this->delete("/admin/categories/{$root->id}")->assertSessionHasErrors('delete');

        $this->module('M')->syncCategories([$leaf->id]);
        $this->delete("/admin/categories/{$leaf->id}")->assertSessionHasErrors('delete');
        $this->get('/admin/categories')->assertSee('leaf');
    }

    public function test_the_tree_offers_a_new_sub_category_with_its_parent_preselected(): void
    {
        $this->site();
        $this->actingAs($this->user('superadmin'));
        $root = Category::create(['title' => 'Root', 'name' => 'root', 'language' => 'fa']);

        $this->get("/admin/categories/create?parent={$root->id}")->assertOk()->assertSee('value="'.$root->id.'" selected', false);
    }
}
