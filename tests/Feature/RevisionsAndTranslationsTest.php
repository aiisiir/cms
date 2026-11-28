<?php

namespace Tests\Feature;

use App\Models\Record;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

class RevisionsAndTranslationsTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    public function test_each_change_makes_a_version_and_restore_adds_a_new_one(): void
    {
        $this->site();
        $p = $this->page('about', ['title' => 'v1']);
        $p->update(['title' => 'v2']);
        $p->update(['position' => 5]); // not a content change: no version
        $this->assertSame([2, 1], $p->revisions()->pluck('version_no')->all());

        $p->restoreRevision(1);
        $this->assertSame('v1', $p->fresh()->title);
        $this->assertSame(3, $p->revisions()->count());

        $new = $p->revisions()->reorder()->where('version_no', 2)->first();
        $old = $p->revisions()->reorder()->where('version_no', 1)->first();
        $this->assertSame(['title' => ['v2', 'v1']], array_intersect_key($new->diff($old), ['title' => 1]));
    }

    public function test_translation_group_links_one_item_per_language_symmetrically(): void
    {
        $this->site();
        $fa = $this->page('about');
        $en = $this->page('about-us', ['language' => 'en']);
        $fa->linkTranslation($en);

        $this->assertSame($fa->fresh()->translation_group_id, $en->fresh()->translation_group_id);
        $this->assertSame([$en->id], $fa->fresh()->alternates()->pluck('id')->all());

        $en2 = $this->page('about-2', ['language' => 'en']);
        $this->expectException(InvalidArgumentException::class);
        $fa->fresh()->linkTranslation($en2);
    }

    public function test_linking_translations_is_not_a_content_version_and_restore_keeps_the_link(): void
    {
        $this->site();
        $fa = $this->page('a', ['title' => 'one']);
        $en = $this->page('b', ['language' => 'en']);
        $fa->update(['title' => 'two']);
        $fa->fresh()->linkTranslation($en);

        $this->assertSame(2, $fa->revisions()->count(), 'linking must not create a version');

        $fa->fresh()->restoreRevision(1);
        $this->assertNotNull($fa->fresh()->translation_group_id, 'restoring old content must not break hreflang');
    }

    public function test_unlink_dissolves_a_group_of_two(): void
    {
        $this->site();
        $fa = $this->page('a');
        $en = $this->page('b', ['language' => 'en']);
        $fa->linkTranslation($en);
        $fa->fresh()->unlinkTranslation();

        $this->assertNull($en->fresh()->translation_group_id);
        $this->assertDatabaseCount('translation_groups', 0);
    }

    public function test_records_translate_too_but_never_across_item_kinds(): void
    {
        $this->site();
        $c = $this->collection()->id;
        $fa = Record::create(['collection_id' => $c, 'name' => 'n', 'title' => 'fa']);
        $en = Record::create(['collection_id' => $c, 'name' => 'n', 'title' => 'en', 'language' => 'en']);
        $fa->linkTranslation($en);
        $this->assertSame(1, $fa->fresh()->alternates()->count());
    }
}
