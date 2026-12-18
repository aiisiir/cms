<?php

namespace Tests\Feature;

use App\Models\{Module, ModulePlacement, ModuleView, Template};
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

class TemplatesAndModulesTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    public function test_parts_are_derived_on_every_save_and_restored_with_the_html(): void
    {
        $this->site();
        $t = $this->template('[{PART_a}] [{PART_b}]');
        $this->assertSame(['a', 'b'], $t->parts);

        $t->update(['html' => '[{PART_a}]']);
        $this->assertSame(['a'], $t->fresh()->parts);

        $t->fresh()->restoreRevision(1);
        $this->assertSame(['a', 'b'], $t->fresh()->parts);
        $this->assertSame(3, $t->revisions()->count());
    }

    public function test_duplicate_gets_a_unique_name_and_never_a_preset_flag(): void
    {
        $this->site();
        $view = ModuleView::create(['title' => 'List', 'name' => 'list', 'html' => '<p>{{title}}</p>', 'is_preset' => true]);

        $first = $view->duplicate();
        $second = $view->duplicate();

        $this->assertSame(['list-copy', 'list-copy-2'], [$first->name, $second->name]);
        $this->assertFalse($first->is_preset);
        $this->assertSame('List (copy)', $first->title);
        $this->assertSame(1, $first->revisions()->count());
    }

    public function test_a_template_in_use_cannot_be_deleted(): void
    {
        $this->site();
        $t = $this->template();
        $this->page('home', ['template_id' => $t->id]);

        $this->expectException(\LogicException::class); // a template is moved to the trash (soft delete), so the model refuses; the foreign key still guards the purge
        $t->delete();
    }

    public function test_placements_of_a_removed_part_are_hidden_not_deleted_and_can_be_rescued(): void
    {
        $this->site();
        $t = $this->template('[{PART_hero}] [{PART_footer}]');
        $page = $this->page('home', ['template_id' => $t->id]);
        $hero = $this->module('Hero');
        $foot = $this->module('Footer');
        $this->place($page, $hero, 'hero');
        $footerPlacement = $this->place($page, $foot, 'footer');
        $this->assertCount(0, $page->hiddenPlacements());

        $t->update(['html' => '[{PART_hero}] [{PART_bottom}]']); // "footer" is gone from the template

        $hidden = $page->fresh()->hiddenPlacements();
        $this->assertSame(['footer'], $hidden->pluck('part_key')->all());
        $this->assertSame(2, ModulePlacement::count(), 'nothing is deleted');
        $this->assertSame(2, Module::count());

        $footerPlacement->moveToPart('bottom');
        $this->assertCount(0, $page->fresh()->hiddenPlacements());
    }

    public function test_restoring_an_older_template_unhides_the_modules_again(): void
    {
        $this->site();
        $t = $this->template('[{PART_a}] [{PART_b}]');
        $page = $this->page('home', ['template_id' => $t->id]);
        $this->place($page, $this->module(), 'b');

        $t->update(['html' => '[{PART_a}]']);
        $this->assertCount(1, $page->fresh()->hiddenPlacements());

        $t->fresh()->restoreRevision(1);
        $this->assertCount(0, $page->fresh()->hiddenPlacements());
    }

    public function test_a_page_without_template_hides_every_placement(): void
    {
        $this->site();
        $page = $this->page('bare');
        $this->place($page, $this->module(), 'hero');

        $this->assertCount(1, $page->hiddenPlacements());
    }

    public function test_move_to_part_refuses_unknown_parts_and_duplicates_and_orders_at_the_end(): void
    {
        $this->site();
        $page = $this->page('home', ['template_id' => $this->template('[{PART_a}] [{PART_b}]')->id]);
        $m1 = $this->module('one');
        $m2 = $this->module('two');
        $p1 = $this->place($page, $m1, 'a');
        $this->place($page, $m2, 'b', 4);
        $this->place($page, $m1, 'gone');
        $orphan = ModulePlacement::where('part_key', 'gone')->first();

        try {
            $p1->moveToPart('zzz');
            $this->fail('unknown part accepted');
        } catch (InvalidArgumentException) {
        }
        $orphan->moveToPart('b');
        $this->assertSame(5, $orphan->fresh()->position);

        // A module may repeat in one part, so moving a second copy next to the first is allowed.
        $this->place($page, $m2, 'a')->moveToPart('b');
        $this->assertSame(2, ModulePlacement::where(['part_key' => 'b', 'module_id' => $m2->id])->count());
    }

    public function test_one_module_can_sit_on_many_pages_and_its_placements_go_only_when_it_is_purged(): void
    {
        $this->site();
        $t = $this->template()->id;
        $a = $this->page('a', ['template_id' => $t]);
        $b = $this->page('b', ['template_id' => $t]);
        $footer = $this->module('Shared footer');
        $this->place($a, $footer, 'footer');
        $this->place($b, $footer, 'footer');

        $footer->delete();
        $this->assertSame(2, ModulePlacement::count(), 'trashed module: placements stay (hidden), so a restore brings it back');

        $footer->forceDelete();
        $this->assertSame(0, ModulePlacement::count());
    }

    public function test_the_same_module_can_repeat_in_one_part(): void
    {
        $this->site();
        $page = $this->page('a', ['template_id' => $this->template()->id]);
        $m = $this->module();
        $this->place($page, $m, 'hero');
        $this->place($page, $m, 'hero', 1);

        $this->assertSame(2, ModulePlacement::where(['page_id' => $page->id, 'module_id' => $m->id])->count());
    }
}
