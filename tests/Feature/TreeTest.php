<?php

namespace Tests\Feature;

use App\Models\{Category, Page};
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

class TreeTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    /** @return array<string, string> slug => "parent/position" */
    private function shape(): array
    {
        $slugs = Page::pluck('slug', 'id');

        return Page::orderBy('id')->get()->mapWithKeys(fn ($p) => [$p->slug => ($slugs[$p->parent_id] ?? '-').'/'.$p->position])->all();
    }

    public function test_move_inside_before_and_after(): void
    {
        $this->site();
        [$home, $about, $gallery, $team] = array_map(fn ($s) => $this->page($s), ['home', 'about', 'gallery', 'team']);
        foreach ([$about, $gallery] as $p) {
            $p->moveTo($home, 'inside');
        }
        $team->moveTo($about, 'inside');
        $this->assertEquals(['home' => '-/0', 'about' => 'home/0', 'gallery' => 'home/1', 'team' => 'about/0'], $this->shape());

        $gallery->moveTo($about, 'before');
        $this->assertSame('home/0', $this->shape()['gallery']);
        $this->assertSame('home/1', $this->shape()['about']);

        $team->moveTo($about, 'after');
        $this->assertEquals(['home' => '-/0', 'gallery' => 'home/0', 'about' => 'home/1', 'team' => 'home/2'], $this->shape());
    }

    public function test_a_page_cannot_move_under_itself_or_a_descendant(): void
    {
        $this->site();
        $a = $this->page('a');
        $b = $this->page('b');
        $b->moveTo($a, 'inside');

        foreach ([[$a, $a], [$a, $b]] as [$moving, $target]) {
            try {
                $moving->moveTo($target, 'inside');
                $this->fail('cycle allowed');
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_cycle_check_uses_database_state_not_stale_copies(): void
    {
        $this->site();
        $a = $this->page('a');
        $b = $this->page('b');
        $staleB = Page::find($b->id); // still believes b is a root page

        $a->moveTo($b, 'inside'); // a is now b's child; $staleB does not know

        $this->expectException(InvalidArgumentException::class);
        $staleB->moveTo($a, 'inside'); // would make b a child of its own child
    }

    public function test_a_failed_move_changes_nothing(): void
    {
        $this->site();
        $a = $this->page('a');
        $b = $this->page('b');
        $b->moveTo($a, 'inside');

        try {
            $a->moveTo($b, 'before');
            $this->fail('moving a node next to its own child must be refused');
        } catch (InvalidArgumentException) {
            // expected
        }
        $this->assertEquals(['a' => '-/0', 'b' => 'a/0'], $this->shape());
    }

    public function test_move_to_root_and_bad_mode(): void
    {
        $this->site();
        $a = $this->page('a');
        $b = $this->page('b');
        $b->moveTo($a, 'inside');
        $b->moveTo(null, 'inside');
        $this->assertNull($b->parent_id);

        $this->expectException(InvalidArgumentException::class);
        $b->moveTo($a, 'sideways');
    }

    public function test_categories_form_a_tree_too(): void
    {
        $this->site();
        $x = Category::create(['title' => 'x', 'name' => 'x']);
        $y = Category::create(['title' => 'y', 'name' => 'y']);
        $y->moveTo($x, 'inside');

        $this->assertSame($x->id, $y->parent_id);
        $this->assertSame([$y->id], $x->children->pluck('id')->all());
    }
}
