<?php

namespace Tests\Feature;

use App\Models\{Category, Module, ModuleView, Page, Record};
use App\Rendering\ModuleData;
use App\Services\MediaStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** One-click independent copies, hidden attachments, and deleting a view that modules use. */
class DuplicateTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('cms.media.disk'));
        $this->site();
        $this->actingAs($this->user('superadmin'));
    }

    public function test_a_record_copy_is_a_draft_with_its_categories_and_media(): void
    {
        $cat = Category::create(['title' => 'C', 'name' => 'c']);
        $media = MediaStore::store(UploadedFile::fake()->image('a.png', 10, 10));
        $r = Record::create(['type' => 'news', 'name' => 'Story', 'title' => 'Story', 'status' => 'published']);
        $r->syncCategories([$cat->id]);
        $r->syncAttachments([$media->id], $media->id, [$media->id]);

        $this->post("/admin/records/{$r->id}/duplicate")->assertRedirect();

        $copy = Record::where('id', '!=', $r->id)->firstOrFail();
        $this->assertSame(['Story (کپی)', 'draft'], [$copy->title, $copy->status->value]);
        $this->assertNotSame($r->slug, $copy->slug);
        $this->assertSame([$cat->id], $copy->categories()->pluck('categories.id')->all());
        $pivot = $copy->attachments()->firstOrFail()->pivot;
        $this->assertTrue((bool) $pivot->is_featured);
        $this->assertFalse((bool) $pivot->is_visible);
    }

    public function test_module_category_and_page_copies_are_independent_records(): void
    {
        $m = $this->module('Block');
        $c = Category::create(['title' => 'Cat', 'name' => 'cat']);
        $p = $this->page('about');

        $this->post("/admin/modules/{$m->id}/duplicate")->assertRedirect();
        $this->post("/admin/categories/{$c->id}/duplicate")->assertRedirect();
        $this->post("/admin/pages/{$p->id}/duplicate")->assertRedirect();

        $this->assertSame(2, Module::count());
        $this->assertSame('Block (کپی)', Module::where('id', '!=', $m->id)->value('title'));
        $this->assertSame('Cat (کپی)', Category::where('id', '!=', $c->id)->value('title'));
        $this->assertSame(2, Page::count());
    }

    public function test_a_hidden_attachment_is_saved_from_the_form_and_left_out_of_the_module_data(): void
    {
        $a = MediaStore::store(UploadedFile::fake()->image('a.png', 10, 10));
        $b = MediaStore::store(UploadedFile::fake()->image('b.png', 10, 10));
        $base = ['name' => 'R', 'language' => 'fa', 'status' => 'published', 'link_mode' => 'detail'];

        $this->post('/admin/records/news', $base + ['attachments' => [$a->id, $b->id], 'visible' => [$a->id]])->assertSessionHasNoErrors();

        $r = Record::firstOrFail();
        $this->assertSame([$a->id], $r->attachments()->wherePivot('is_visible', true)->pluck('media_assets.id')->all());
        $images = ModuleData::build($this->module(), $this->page('q'), 'jalali')['records'][0]['attachments']['images'];
        $this->assertCount(1, $images);
    }

    public function test_deleting_a_view_trashes_it_and_its_modules_keep_the_link(): void
    {
        $v = ModuleView::create(['title' => 'V', 'name' => 'v', 'html' => '<p>x</p>']);
        $m = $this->module('Uses', ['view_id' => $v->id]);

        $this->get("/admin/views/{$v->id}/edit")->assertOk()->assertSee('Uses');
        $this->delete("/admin/views/{$v->id}")->assertRedirect('/admin/views');

        $this->assertSame($v->id, $m->fresh()->view_id); // the link waits for a restore; a trashed view is not found, so the default view prints
        $this->assertNull(ModuleView::find($v->id));
        $this->assertNotNull(ModuleView::onlyTrashed()->find($v->id));
    }
}
