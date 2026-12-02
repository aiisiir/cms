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
            ->assertSee('adm-is-disabled', false)->assertSee('غیرفعال')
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

    public function test_content_and_archive_layouts_are_the_home_layout_until_made_independent_and_can_be_reset(): void
    {
        $this->signIn();
        $page = $this->page2();
        $m = $this->module(attrs: ['title' => 'Shared']);
        $this->place($page, $m, 'a');
        $other = $this->template('[{PART_a}]|[{PART_z}]', 'content-tpl');

        $this->get("/admin/pages/{$page->id}/layout/content")->assertOk()->assertSee('ساخت چیدمان مستقل');
        $this->get("/admin/pages/{$page->id}/layout/nope")->assertNotFound();
        $this->assertTrue($page->fresh()->isIndependent('home'));
        $this->assertFalse($page->fresh()->isIndependent('content'));
        $this->post("/admin/pages/{$page->id}/layout", ['module_id' => $m->id, 'part_key' => 'a', 'variant' => 'content'])->assertSessionHasErrors('part_key');

        // Independent: its own template and a COPY of the home placements that fit it.
        $this->post("/admin/pages/{$page->id}/layout/content/independent", ['template_id' => $other->id])->assertRedirect();
        $page = $page->fresh();
        $this->assertSame($other->id, $page->content_template_id);
        $this->assertSame(1, ModulePlacement::where(['page_id' => $page->id, 'variant' => 'content', 'part_key' => 'a'])->count());
        $this->assertSame(1, ModulePlacement::where(['page_id' => $page->id, 'variant' => 'home'])->count(), 'the home layout is untouched');

        $this->post("/admin/pages/{$page->id}/layout", ['module_id' => $m->id, 'part_key' => 'z', 'variant' => 'content'])->assertSessionHasNoErrors();
        $this->assertSame(1, ModulePlacement::where(['page_id' => $page->id, 'variant' => 'home'])->count());
        $this->assertSame(['a', 'z'], ModulePlacement::where(['page_id' => $page->id, 'variant' => 'content'])->orderBy('part_key')->pluck('part_key')->all());

        $this->delete("/admin/pages/{$page->id}/layout/content/independent")->assertRedirect();
        $this->assertNull($page->fresh()->content_template_id);
        $this->assertSame(0, ModulePlacement::where(['page_id' => $page->id, 'variant' => 'content'])->count());
        $this->assertSame(1, ModulePlacement::where(['page_id' => $page->id, 'variant' => 'home'])->count());
    }
}
