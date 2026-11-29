<?php

namespace Tests\Feature;

use App\Models\{Collection, MediaAsset, Module, Record, Role, User};
use App\Services\MediaStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** Panel: media library, record attachments, collection edit/delete, revision history. */
class MediaAdminTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('cms.media.disk'));
        $this->site();
        $role = Role::create(['key' => 'superadmin', 'name' => 'Super admin']);
        $this->actingAs(User::create(['name' => 'Ali', 'email' => 'a@example.test', 'password' => 'secret-pass-123', 'role_id' => $role->id, 'is_active' => true]));
    }

    public function test_files_are_uploaded_by_json_with_per_file_errors_and_listed(): void
    {
        $res = $this->postJson('/admin/media', ['files' => [UploadedFile::fake()->image('ok.png', 20, 20), UploadedFile::fake()->create('bad.svg', 1, 'image/svg+xml')]])->assertOk();

        $this->assertCount(1, $res->json('uploaded'));
        $this->assertSame('bad.svg', $res->json('errors.0.file'));
        $this->assertSame(1, MediaAsset::count());
        $this->get('/admin/media')->assertOk()->assertSee('ok')->assertSee('data-dropzone', false);
    }

    public function test_a_plain_form_upload_redirects_back(): void
    {
        $this->post('/admin/media', ['files' => [UploadedFile::fake()->image('a.png', 10, 10)]])->assertRedirect()->assertSessionHas('status');
        $this->assertSame(1, MediaAsset::count());
    }

    public function test_texts_are_edited_and_name_stays_required(): void
    {
        $a = MediaStore::store(UploadedFile::fake()->image('a.png', 10, 10));

        $this->put("/admin/media/{$a->id}", ['name' => '', 'language' => 'fa'])->assertSessionHasErrors('name');
        $this->put("/admin/media/{$a->id}", ['name' => 'logo', 'alt' => 'Our logo', 'language' => 'fa'])->assertSessionHasNoErrors();
        $this->assertSame(['logo', 'Our logo'], [$a->fresh()->name, $a->fresh()->alt]);
        $this->get("/admin/media/{$a->id}/edit")->assertOk()->assertSee('Our logo');
    }

    public function test_a_used_file_is_refused_unless_deleted_everywhere_on_purpose(): void
    {
        $a = MediaStore::store(UploadedFile::fake()->image('a.png', 10, 10));
        $r = Record::create(['collection_id' => $this->collection()->id, 'name' => 'n', 'title' => 'Uses it']);
        $r->syncAttachments([$a->id]);

        $this->delete("/admin/media/{$a->id}")->assertSessionHasErrors('delete');
        $this->get("/admin/media/{$a->id}/edit")->assertSee('Uses it');
        $this->assertNotNull(MediaAsset::find($a->id));

        $this->delete("/admin/media/{$a->id}/everywhere")->assertSessionHasErrors('confirm');
        $this->assertNotNull(MediaAsset::find($a->id));

        $this->delete("/admin/media/{$a->id}/everywhere", ['confirm' => 1])->assertRedirect('/admin/media');
        $this->assertNull(MediaAsset::find($a->id));
        $this->assertNotNull(MediaAsset::onlyTrashed()->find($a->id));
        $this->assertSame(0, $r->attachments()->count());

        $this->post("/admin/trash/media/{$a->id}/restore")->assertRedirect();
        $this->assertNotNull(MediaAsset::find($a->id));
    }

    public function test_a_file_linked_inside_written_text_cannot_be_deleted_even_everywhere(): void
    {
        $a = MediaStore::store(UploadedFile::fake()->image('a.png', 10, 10));
        $r = Record::create(['collection_id' => $this->collection()->id, 'name' => 'n', 'title' => 'Has text', 'content' => '<p><img src="/media/'.$a->id.'/a.png" alt=""></p>']);
        $r->syncAttachments([$a->id]);

        $this->get("/admin/media/{$a->id}/edit")->assertSee('Has text');
        $this->delete("/admin/media/{$a->id}/everywhere", ['confirm' => 1])->assertSessionHasErrors('delete');
        $this->assertNotNull(MediaAsset::find($a->id));
        $this->assertSame(1, $r->attachments()->count(), 'the failed attempt detached nothing');
    }

    public function test_a_record_form_saves_attachments_and_an_explicit_featured_image(): void
    {
        $a = MediaStore::store(UploadedFile::fake()->image('a.png', 10, 10));
        $b = MediaStore::store(UploadedFile::fake()->image('b.png', 10, 10));
        $c = $this->collection('news');
        $base = ['name' => 'R', 'language' => 'fa', 'status' => 'draft', 'link_mode' => 'detail'];

        $this->post("/admin/collections/{$c->id}/records", $base + ['attachments' => [$a->id, $b->id], 'featured_id' => $b->id])->assertSessionHasNoErrors();
        $r = Record::firstOrFail();
        $this->assertSame($b->id, (int) $r->attachments()->wherePivot('is_featured', true)->value('media_assets.id'));

        $this->put("/admin/records/{$r->id}", $base + ['attachments' => [$a->id], 'featured_id' => $b->id])->assertSessionHasErrors('featured_id');
        $this->get("/admin/records/{$r->id}/edit")->assertOk()->assertSee('پیوست‌ها');
    }

    public function test_revisions_are_append_only_and_a_restore_adds_a_noted_version_from_the_panel(): void
    {
        $c = $this->collection('news');
        $r = Record::create(['collection_id' => $c->id, 'name' => 'v1', 'title' => 'One', 'status' => 'published']);
        $r->update(['title' => 'Two']);

        $this->post("/admin/records/{$r->id}/revisions/1/restore")->assertRedirect();
        $this->assertSame(['One', 3, 'restored from version 1'], [$r->fresh()->title, $r->revisions()->count(), $r->revisions()->first()->note]);
        $this->get("/admin/records/{$r->id}/edit")->assertOk()->assertSee('بازگردانی');

        $this->expectException(\LogicException::class);
        $r->revisions()->first()->update(['note' => 'tampered']);
    }

    public function test_a_revision_cannot_be_deleted_one_by_one(): void
    {
        $r = Record::create(['collection_id' => $this->collection()->id, 'name' => 'x']);

        $this->expectException(\LogicException::class);
        $r->revisions()->first()->delete();
    }

    public function test_restoring_a_version_whose_slug_is_taken_opens_the_form_filled_with_it_and_asks_for_a_new_slug(): void
    {
        $c = $this->collection()->id;
        $r = Record::create(['collection_id' => $c, 'name' => 'n', 'title' => 'Old title', 'slug' => 'old-slug']);
        $r->update(['title' => 'New title', 'slug' => 'new-slug']);
        Record::create(['collection_id' => $c, 'name' => 'other', 'slug' => 'old-slug']);

        $this->post("/admin/records/{$r->id}/revisions/1/restore")
            ->assertRedirect("/admin/records/{$r->id}/edit")
            ->assertSessionHasErrors('slug')
            ->assertSessionHasInput('title', 'Old title');
        $this->assertSame('New title', $r->fresh()->title);
    }

    public function test_lists_are_searched_filtered_and_sorted_with_wildcards_treated_as_text(): void
    {
        $c = $this->collection()->id;
        Record::create(['collection_id' => $c, 'name' => 'alpha', 'title' => '100% door']);
        Record::create(['collection_id' => $c, 'name' => 'beta', 'title' => 'window', 'status' => 'published']);

        $url = "/admin/collections/{$c}/records";
        $this->get($url.'?q=100%25')->assertSee('100% door')->assertDontSee('window');
        $this->get($url.'?q=%25')->assertSee('100% door')->assertDontSee('window');
        $this->get($url.'?status=published')->assertSee('window')->assertDontSee('100% door');
        $this->get($url.'?sort=name&dir=asc')->assertSeeInOrder(['alpha', 'beta']);
        $this->get($url.'?sort=password')->assertOk();

        MediaStore::store(UploadedFile::fake()->image('cat.png', 10, 10));
        MediaStore::store(UploadedFile::fake()->create('doc.pdf', 5, 'application/pdf'));
        $this->get('/admin/media?q=cat')->assertSee('cat')->assertDontSee('.pdf');
        $this->get('/admin/media?kind=image')->assertDontSee('.pdf');
    }

    public function test_the_editor_picker_lists_files_as_json_with_the_same_filters(): void
    {
        $img = MediaStore::store(UploadedFile::fake()->image('cat.png', 10, 10));
        MediaStore::store(UploadedFile::fake()->create('doc.pdf', 5, 'application/pdf'));

        $this->getJson('/admin/media/picker?kind=image')->assertOk()->assertJsonCount(1)->assertJsonPath('0.url', $img->controllerUrl())->assertJsonPath('0.kind', 'image');
        $this->getJson('/admin/media/picker')->assertJsonCount(2);
    }

    public function test_collections_are_renamed_freely_but_deleted_only_when_nothing_uses_them(): void
    {
        $c = $this->collection('news');
        $this->put("/admin/collections/{$c->id}", ['title' => 'Renamed', 'name' => 'renamed', 'type_key' => 'news'])->assertSessionHasNoErrors();
        Record::create(['collection_id' => $c->id, 'name' => 'x']);

        $this->delete("/admin/collections/{$c->id}")->assertSessionHasErrors('delete');

        Record::withTrashed()->get()->each->forceDelete();
        Module::create(['type_key' => 'records', 'title' => 'm', 'collection_id' => $c->id]);
        $this->delete("/admin/collections/{$c->id}")->assertSessionHasErrors('delete');

        Module::withTrashed()->get()->each->forceDelete();
        $this->delete("/admin/collections/{$c->id}")->assertRedirect('/admin/collections');
        $this->assertNull(Collection::find($c->id));
    }
}
