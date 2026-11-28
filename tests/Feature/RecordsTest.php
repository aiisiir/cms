<?php

namespace Tests\Feature;

use App\Enums\Status;
use App\Models\{Category, Record};
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

class RecordsTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    public function test_record_takes_site_and_default_language_and_sanitizes_content(): void
    {
        $site = $this->site();
        $r = Record::create(['collection_id' => $this->collection()->id, 'name' => 'n', 'title' => 'Hello', 'content' => '<p>ok</p><script>alert(1)</script>']);

        $this->assertSame($site->id, $r->site_id);
        $this->assertSame('fa', $r->language);
        $this->assertSame(Status::Draft, $r->fresh()->status);
        $this->assertStringNotContainsString('script', $r->content);
        $this->assertStringContainsString('<p>ok</p>', $r->content);
    }

    public function test_explicit_language_is_kept_and_page_scope_shows_only_matching_published_records(): void
    {
        $this->site();
        $c = $this->collection()->id;
        Record::create(['collection_id' => $c, 'name' => 'n', 'title' => 'fa', 'status' => 'published']);
        Record::create(['collection_id' => $c, 'name' => 'n', 'title' => 'en', 'language' => 'en', 'status' => 'published']);
        Record::create(['collection_id' => $c, 'name' => 'n', 'title' => 'draft']);

        $this->assertSame(['fa'], Record::forLanguage('fa')->pluck('title')->all());
        $this->assertSame(['en'], Record::forLanguage('en')->pluck('title')->all());
    }

    public function test_language_must_exist_in_the_site_locales(): void
    {
        $this->site();
        $this->expectException(QueryException::class);
        Record::create(['collection_id' => $this->collection()->id, 'name' => 'n', 'title' => 'x', 'language' => 'de']);
    }

    public function test_slug_is_unique_per_site_and_language_only(): void
    {
        $this->site();
        $this->page('about');
        $this->page('about', ['language' => 'en']);

        $this->expectException(QueryException::class);
        $this->page('about');
    }

    public function test_keywords_are_normalised_deduplicated_and_shared(): void
    {
        $this->site();
        $r = Record::create(['collection_id' => $this->collection()->id, 'name' => 'n', 'title' => 'k']);
        $r->syncKeywords(['كتاب', 'کتاب ', 'Door', 'door']);

        $this->assertEqualsCanonicalizing(['کتاب', 'door'], $r->keywords()->pluck('word')->all());
    }

    public function test_categories_attach_to_records_and_pages(): void
    {
        $this->site();
        $cat = Category::create(['title' => 'News', 'name' => 'news']);
        $r = Record::create(['collection_id' => $this->collection()->id, 'name' => 'n', 'title' => 'r']);
        $p = $this->page('p');
        $r->categories()->attach($cat);
        $p->categories()->attach($cat);

        $this->assertSame(1, $r->categories()->count());
        $this->assertSame(1, $p->categories()->count());
    }
}
