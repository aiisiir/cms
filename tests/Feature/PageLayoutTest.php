<?php

namespace Tests\Feature;

use App\Admin\PageLayout;
use App\Models\{Module, ModulePlacement, Role, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** The layout screen: parts in template order, hidden and disabled modules shown apart, add/move/remove/reorder. */
class PageLayoutTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    private function signIn(): void
    {
        $this->site();
        $role = Role::create(['key' => 'superadmin', 'name' => 'Super admin']);
        $this->actingAs(User::create(['name' => 'Ali', 'email' => 'a@example.test', 'password' => 'secret-pass-123', 'role_id' => $role->id, 'is_active' => true]));
    }

    /** A page whose template has the parts b then a (order of appearance, not alphabetical). */
    private function page2(): \App\Models\Page
    {
        return $this->page('p', ['template_id' => $this->template('[{PART_b}]|[{PART_a}]')->id]);
    }

    public function test_the_view_model_lists_parts_in_template_order_and_separates_hidden_and_disabled(): void
    {
        $this->site();
        $page = $this->page2();
        $on = $this->module(attrs: ['title' => 'On']);
        $off = $this->module(attrs: ['title' => 'Off', 'is_enabled' => false]);
        $lost = $this->module(attrs: ['title' => 'Lost']);
        $this->place($page, $on, 'a');
        $this->place($page, $off, 'b');
        $this->place($page, $lost, 'gone'); // the template has no part "gone"

        $layout = PageLayout::build($page->fresh('template'));

        $this->assertSame(['b', 'a'], array_keys($layout['parts']));
        $this->assertSame([false], array_column($layout['parts']['b'], 'enabled'));
        $this->assertSame(['Lost'], array_column($layout['hidden'], 'title'));
        $this->assertSame('[{MODULE_'.$on->id.'}]', $layout['parts']['a'][0]['shortcode']);
    }

    public function test_the_screen_shows_hidden_and_disabled_modules_with_their_labels(): void
    {
        $this->signIn();
        $page = $this->page2();
        $this->place($page, $this->module(attrs: ['title' => 'Off', 'is_enabled' => false]), 'a');
        $this->place($page, $this->module(attrs: ['title' => 'Lost']), 'gone');

        $this->get("/admin/pages/{$page->id}/layout")->assertOk()
            ->assertSee('adm-is-hidden', false)->assertSee('ناپیدا')
            ->assertSee('adm-is-disabled', false)->assertSee('ماژول خاموش است')
            ->assertSee('data-copy="[{MODULE_', false);
    }

    public function test_modules_can_be_added_repeated_moved_and_removed(): void
    {
        $this->signIn();
        $page = $this->page2();
        $m = $this->module();

        $this->post("/admin/pages/{$page->id}/layout", ['module_id' => $m->id, 'part_key' => 'a'])->assertSessionHasNoErrors();
        $this->post("/admin/pages/{$page->id}/layout", ['module_id' => $m->id, 'part_key' => 'a']); // the same module again
        $this->post("/admin/pages/{$page->id}/layout", ['module_id' => $m->id, 'part_key' => 'nope'])->assertSessionHasErrors('part_key');
        $this->assertSame([0 + 1, 2], ModulePlacement::where('page_id', $page->id)->orderBy('position')->pluck('position')->all());

        $lost = $this->place($page, $m, 'gone');
        $this->post("/admin/pages/{$page->id}/layout/{$lost->id}/move", ['part_key' => 'b'])->assertSessionHasNoErrors();
        $this->assertSame('b', $lost->fresh()->part_key);

        $this->delete("/admin/pages/{$page->id}/layout/{$lost->id}");
        $this->assertNull(ModulePlacement::find($lost->id));
        $this->assertNotNull(Module::find($m->id), 'only the place is removed, never the module');
    }

    public function test_drag_and_drop_saves_the_whole_arrangement_or_nothing(): void
    {
        $this->signIn();
        $page = $this->page2();
        [$x, $y, $z] = [$this->place($page, $this->module(), 'a', 0), $this->place($page, $this->module(), 'a', 1), $this->place($page, $this->module(), 'b', 0)];

        $this->putJson("/admin/pages/{$page->id}/layout", ['order' => ['a' => [$y->id], 'b' => [$z->id, $x->id]]])->assertOk();
        $this->assertSame([['a', 0], ['b', 1], ['b', 0]], [[$y->fresh()->part_key, $y->fresh()->position], [$x->fresh()->part_key, $x->fresh()->position], [$z->fresh()->part_key, $z->fresh()->position]]);

        $other = $this->page('other', ['template_id' => $page->template_id]);
        $foreign = $this->place($other, $this->module(), 'a');
        $this->putJson("/admin/pages/{$page->id}/layout", ['order' => ['a' => [$x->id, $foreign->id]]])->assertStatus(422);
        $this->assertSame('b', $x->fresh()->part_key, 'the refused request changed nothing');
        $this->putJson("/admin/pages/{$page->id}/layout", ['order' => ['nope' => [$x->id]]])->assertStatus(422);
    }

    public function test_a_new_module_is_created_in_the_part_toggled_edited_and_the_template_changed(): void
    {
        $this->signIn();
        $page = $this->page2();

        $this->post("/admin/pages/{$page->id}/layout", ['type_key' => 'link', 'part_key' => 'a'])->assertSessionHasNoErrors();
        $this->post("/admin/pages/{$page->id}/layout", ['type_key' => 'nope', 'part_key' => 'a'])->assertSessionHasErrors('type_key');
        $placement = ModulePlacement::where('page_id', $page->id)->firstOrFail();
        $module = $placement->module;
        $this->assertSame(['link', 'a'], [$module->type_key, $placement->part_key]);

        $this->put("/admin/modules/{$module->id}/quick", ['is_enabled' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($module->fresh()->is_enabled);
        $this->put("/admin/modules/{$module->id}/quick", ['title' => 'Links', 'show_title' => 0, 'record_limit' => 3, 'icons' => 'phone'])->assertSessionHasNoErrors();
        $this->assertSame(['Links', false, 3, false], [$module->fresh()->title, $module->fresh()->show_title, $module->fresh()->record_limit, $module->fresh()->is_enabled], 'only the sent fields changed');

        $other = $this->template('[{PART_z}]', 'other');
        $this->put("/admin/pages/{$page->id}/layout/template", ['template_id' => $other->id])->assertSessionHasNoErrors();
        $this->assertSame($other->id, $page->fresh()->template_id);
        $this->get("/admin/pages/{$page->id}/layout")->assertOk()->assertSee('ناپیدا');
    }

    public function test_creating_a_module_from_the_layout_needs_the_modules_permission(): void
    {
        $this->site();
        $role = Role::create(['key' => 'editor', 'name' => 'Editor']);
        $role->permissions()->create(['permission' => 'pages.manage']);
        $this->actingAs(User::create(['name' => 'E', 'email' => 'e@example.test', 'password' => 'secret-pass-123', 'role_id' => $role->id, 'is_active' => true]));
        $page = $this->page2();

        $this->post("/admin/pages/{$page->id}/layout", ['type_key' => 'news', 'part_key' => 'a'])->assertForbidden();
    }

    public function test_duplicate_makes_an_independent_module_and_categories_are_saved_from_the_popup(): void
    {
        $this->signIn();
        $page = $this->page2();
        $this->post("/admin/pages/{$page->id}/layout", ['type_key' => 'news', 'part_key' => 'a']);
        $placement = ModulePlacement::where('page_id', $page->id)->firstOrFail();
        $leaf = \App\Models\Category::create(['title' => 'L', 'name' => 'l', 'language' => 'fa']);

        $this->put("/admin/modules/{$placement->module_id}/quick", ['categories_sent' => 1, 'categories' => [$leaf->id]])->assertSessionHasNoErrors();
        $this->assertSame([$leaf->id], $placement->module->categories()->pluck('categories.id')->all());
        $this->post("/admin/pages/{$page->id}/layout/{$placement->id}/duplicate")->assertSessionHasNoErrors();

        $this->assertSame(2, ModulePlacement::where('page_id', $page->id)->count());
        $clone = ModulePlacement::where('page_id', $page->id)->where('id', '!=', $placement->id)->firstOrFail()->module;
        $this->assertNotSame($placement->module_id, $clone->id);
        $this->assertSame([$leaf->id], $clone->categories()->pluck('categories.id')->all());
        $this->put("/admin/modules/{$placement->module_id}/quick", ['categories_sent' => 1])->assertSessionHasNoErrors();
        $this->assertSame([], $placement->module->categories()->pluck('categories.id')->all(), 'none ticked clears the filter');
    }
}
