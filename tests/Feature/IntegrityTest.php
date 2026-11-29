<?php

namespace Tests\Feature;

use App\Models\{AuditEvent, Keyword, Page, Record, Revision};
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** Database-level guarantees: atomic writes, domain constraints, referential integrity, orphan cleanup. */
class IntegrityTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    public function test_a_failure_while_writing_the_revision_rolls_back_the_page_and_its_audit_event(): void
    {
        $this->site();
        Revision::creating(fn () => throw new RuntimeException('disk full'));

        try {
            $this->page('about');
            $this->fail('the exception must propagate');
        } catch (RuntimeException) {
            // expected
        } finally {
            Revision::flushEventListeners();
        }

        $this->assertSame(0, Page::count(), 'no page without its history');
        $this->assertSame(0, AuditEvent::count(), 'no audit event for a change that did not happen');
    }

    public function test_database_rejects_values_outside_the_status_and_locale_domains(): void
    {
        $site = $this->site();
        $row = ['site_id' => $site->id, 'language' => 'fa', 'title' => 't', 'slug' => 's', 'created_at' => now(), 'updated_at' => now()];

        try {
            DB::table('pages')->insert($row + ['status' => 'bogus']);
            $this->fail('invalid status accepted');
        } catch (QueryException) {
            $this->assertDatabaseCount('pages', 0);
        }

        $this->expectException(QueryException::class);
        DB::table('locales')->insert(['site_id' => $site->id, 'code' => 'xx', 'name' => 'x', 'direction' => 'up', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_page_with_children_cannot_be_deleted_and_nothing_is_logged_for_the_attempt(): void
    {
        $this->site();
        $parent = $this->page('parent');
        $this->page('child')->moveTo($parent, 'inside');

        try {
            $parent->delete();
            $this->fail('delete must be refused while children exist');
        } catch (\DomainException) {
            // expected: the guard in Page::booted()
        }

        $this->assertSame(2, Page::count());
        $this->assertDatabaseMissing('audit_events', ['action' => 'page.deleted']);
        $this->assertSame(1, $parent->revisions()->count(), 'history survives the refused delete');
    }

    public function test_deleting_a_record_purges_its_history_categories_and_keywords(): void
    {
        $this->site();
        $record = Record::create(['collection_id' => $this->collection()->id, 'name' => 'n', 'title' => 'bye']);
        $record->syncKeywords(['door']);
        $record->categories()->attach(\App\Models\Category::create(['title' => 'c', 'name' => 'c']));

        $record->delete();
        $this->assertDatabaseCount('revisions', 1); // the trash keeps the history

        $record->forceDelete();

        $this->assertDatabaseCount('revisions', 0);
        $this->assertDatabaseCount('categorizables', 0);
        $this->assertDatabaseCount('keywordables', 0);
        $this->assertDatabaseCount('keywords', 1); // the shared word itself stays reusable
        $this->assertDatabaseHas('audit_events', ['action' => 'record.deleted', 'subject_id' => $record->id]);
    }

    public function test_the_same_keyword_is_one_row_however_often_it_is_synced(): void
    {
        $this->site();
        $c = $this->collection()->id;
        $a = Record::create(['collection_id' => $c, 'name' => 'n', 'title' => 'a']);
        $b = Record::create(['collection_id' => $c, 'name' => 'n', 'title' => 'b']);
        $a->syncKeywords(['Door', 'door']);
        $a->syncKeywords(['door']);
        $b->syncKeywords(['door', 'window']);

        $this->assertSame(2, Keyword::count());
        $this->assertSame(['door'], $a->keywords()->pluck('word')->all());
    }

    public function test_timestamps_are_stored_in_utc(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
    }
}
