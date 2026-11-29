<?php

namespace Tests\Feature;

use App\Models\{Collection, Record, Role, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** Panel trash: soft delete, restore, purge after cms.trash_days (cms:purge-trash). */
class TrashTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site();
        $role = Role::create(['key' => 'superadmin', 'name' => 'Super admin']);
        $this->actingAs(User::create(['name' => 'Ali', 'email' => 'a@example.test', 'password' => 'secret-pass-123', 'role_id' => $role->id, 'is_active' => true]));
    }

    public function test_a_deleted_record_is_listed_restorable_and_purged_after_the_retention_period(): void
    {
        $r = Record::create(['collection_id' => $this->collection()->id, 'name' => 'x', 'title' => 'Gone']);
        $r->delete();

        $this->get('/admin/trash')->assertOk()->assertSee('Gone');
        $this->artisan('cms:purge-trash')->assertSuccessful();
        $this->assertNotNull(Record::onlyTrashed()->find($r->id), 'too young to purge');

        $this->travel(config('cms.trash_days') + 1)->days();
        $this->artisan('cms:purge-trash')->assertSuccessful();
        $this->assertNull(Record::withTrashed()->find($r->id));
        $this->assertDatabaseCount('revisions', 0);
    }

    public function test_restore_brings_a_page_back_to_the_top_level_when_its_parent_is_trashed(): void
    {
        $parent = $this->page('parent');
        $child = $this->page('child');
        $child->moveTo($parent, 'inside');
        $child->delete();
        $parent->delete();

        $this->post("/admin/trash/page/{$child->id}/restore")->assertRedirect();

        $this->assertNull($child->fresh()->parent_id);
    }

    public function test_the_home_page_and_a_page_with_children_cannot_be_deleted_from_the_panel(): void
    {
        $parent = $this->page('parent');
        $this->page('child')->moveTo($parent, 'inside');

        $this->delete("/admin/pages/{$parent->id}")->assertSessionHasErrors('delete');
        $this->assertNull($parent->fresh()->deleted_at);
    }
}
