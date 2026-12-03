<?php

namespace Tests\Feature;

use App\Enums\Status;
use App\Models\{Category, Module, ModulePlacement, Page};
use App\Services\PageCopier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

class PageCopyTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    private function source(): Page
    {
        $page = $this->page('about', ['title' => 'About', 'status' => 'published', 'content' => '<p>Hi</p>', 'template_id' => $this->template()->id]);
        $this->place($page, $this->module('Footer'), 'footer');
        $this->place($page, $this->module('Hero'), 'hero', 3);
        $page->categories()->attach(Category::create(['title' => 'c', 'name' => 'c']));
        $page->syncKeywords(['door']);

        return $page;
    }

    public function test_copy_is_a_draft_with_a_fresh_slug_and_keeps_content_template_taxonomy_and_placements(): void
    {
        $this->site();
        $src = $this->source();

        $copy = app(PageCopier::class)->copy($src, null);
        $second = app(PageCopier::class)->copy($src, null);

        $this->assertSame(['about-copy', 'about-copy-2'], [$copy->slug, $second->slug]);
        $this->assertSame(['About (copy)', 'about (copy)'], [$copy->title, $copy->name]);
        $this->assertSame(Status::Draft, $copy->status);
        $this->assertSame('<p>Hi</p>', $copy->content);
        $this->assertSame($src->template_id, $copy->template_id);
        $this->assertSame(1, $copy->categories()->count());
        $this->assertSame(['door'], $copy->keywords()->pluck('word')->all());
        $this->assertNull($copy->translation_group_id);
        $this->assertSame(Status::Published, $src->fresh()->status, 'the source is untouched');
        $this->assertSame(1, $copy->revisions()->count());
        $this->assertEqualsCanonicalizing(['footer:0', 'hero:3'], $copy->placements()->get()->map(fn ($p) => $p->part_key.':'.$p->position)->all());
    }

    public function test_modules_are_shared_by_default_and_cloned_on_request(): void
    {
        $this->site();
        $src = $this->source();
        $sourceModules = $src->placements()->pluck('module_id')->sort()->values()->all();

        $shared = app(PageCopier::class)->copy($src, null);
        $this->assertSame($sourceModules, $shared->placements()->pluck('module_id')->sort()->values()->all());
        $this->assertSame(2, Module::count());

        $cloned = app(PageCopier::class)->copy($src, null, 'inside', cloneModules: true);
        $this->assertSame(4, Module::count());
        $this->assertEmpty(array_intersect($sourceModules, $cloned->placements()->pluck('module_id')->all()));
        $this->assertEqualsCanonicalizing(['Footer', 'Hero'], $cloned->placements()->with('module')->get()->pluck('module.title')->all());
    }

    public function test_copy_lands_inside_before_or_after_the_target(): void
    {
        $this->site();
        $src = $this->source();
        $home = $this->page('home');
        $other = $this->page('other');
        $other->moveTo($home, 'inside');

        $inside = app(PageCopier::class)->copy($src, $home, 'inside');
        $before = app(PageCopier::class)->copy($src, $other, 'before');

        $this->assertSame($home->id, $inside->parent_id);
        $this->assertSame($home->id, $before->parent_id);
        $this->assertLessThan($other->fresh()->position, $before->fresh()->position);
        $this->assertSame([0, 1, 2], $home->children()->pluck('position')->all());
    }

    public function test_a_failed_copy_leaves_nothing_behind(): void
    {
        $this->site();
        $src = $this->source();
        $pagesBefore = Page::count();
        $modulesBefore = Module::count();
        $placementsBefore = ModulePlacement::count();
        ModulePlacement::creating(fn () => throw new RuntimeException('boom'));

        try {
            app(PageCopier::class)->copy($src, null, 'inside', cloneModules: true);
            $this->fail('the exception must propagate');
        } catch (RuntimeException) {
        } finally {
            ModulePlacement::flushEventListeners();
        }

        $this->assertSame([$pagesBefore, $modulesBefore, $placementsBefore], [Page::count(), Module::count(), ModulePlacement::count()]);
    }

    public function test_the_tree_dialogs_copy_and_move_to_a_chosen_place(): void
    {
        $this->site();
        $this->actingAs($this->user('superadmin'));
        $a = $this->page('a');
        $b = $this->page('b');

        $this->post("/admin/pages/{$a->id}/move", ['target_id' => $b->id, 'mode' => 'inside'])->assertRedirect('/admin/pages');
        $this->assertSame($b->id, $a->fresh()->parent_id);
        $this->post("/admin/pages/{$b->id}/move", ['target_id' => $a->id, 'mode' => 'inside'])->assertSessionHasErrors('transfer'); // into its own sub-page

        $this->post("/admin/pages/{$a->id}/copy", ['target_id' => '', 'mode' => 'inside'])->assertRedirect();
        $copy = Page::where('slug', 'a-copy')->firstOrFail();
        $this->assertNull($copy->parent_id);
        $this->assertSame(Status::Draft, $copy->status);
        $this->get('/admin/pages')->assertOk()->assertSee('a-copy');
    }
}
