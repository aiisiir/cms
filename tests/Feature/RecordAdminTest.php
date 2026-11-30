<?php

namespace Tests\Feature;

use App\Models\{Category, Collection, Record, Role, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** The panel's collections and record forms. */
class RecordAdminTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    private function signIn(): Collection
    {
        $this->site();
        $role = Role::create(['key' => 'superadmin', 'name' => 'Super admin']);
        $this->actingAs(User::create(['name' => 'Ali', 'email' => 'a@example.test', 'password' => 'secret-pass-123', 'role_id' => $role->id, 'is_active' => true]));

        return $this->collection('news');
    }

    private function base(array $extra = []): array
    {
        return $extra + ['name' => 'Opening', 'language' => 'fa', 'status' => 'published', 'link_mode' => 'detail']; // the caller's keys win
    }

    public function test_a_collection_is_created_with_a_valid_unique_name(): void
    {
        $this->signIn();

        $this->post('/admin/collections', ['title' => 'Links', 'name' => 'links', 'type_key' => 'link'])->assertSessionHasNoErrors();
        $this->post('/admin/collections', ['title' => 'Again', 'name' => 'links', 'type_key' => 'link'])->assertSessionHasErrors('name');
        $this->post('/admin/collections', ['title' => 'Bad', 'name' => 'Bad Name!', 'type_key' => 'link'])->assertSessionHasErrors('name');
        $this->get('/admin/collections')->assertOk()->assertSee('Links');
    }

    public function test_a_record_is_created_with_slug_jalali_date_and_the_display_timezone(): void
    {
        $c = $this->signIn();

        $this->post("/admin/collections/{$c->id}/records", $this->base(['title' => 'Grand Opening', 'record_date' => '2026-03-21T00:30']))->assertSessionHasNoErrors();

        $r = Record::firstOrFail();
        $this->assertSame(['grand-opening', '2026-03-20 21:00:00', '1405/01/01'], [$r->slug, $r->record_date->utc()->format('Y-m-d H:i:s'), $r->record_date_jalali]);
        $this->get("/admin/records/{$r->id}/edit")->assertOk()->assertSee('value="2026-03-21T00:30"', false);
    }

    public function test_the_title_is_optional_and_a_second_record_with_the_same_slug_gets_its_id(): void
    {
        $c = $this->signIn();
        $this->post("/admin/collections/{$c->id}/records", $this->base());
        $this->post("/admin/collections/{$c->id}/records", $this->base());

        [$a, $b] = Record::orderBy('id')->get();
        $this->assertNull($a->title);
        $this->assertSame(['opening', 'opening-'.$b->id], [$a->slug, $b->slug]);
    }

    public function test_editing_keeps_the_published_slug_unless_it_is_changed_on_purpose_and_it_must_stay_unique(): void
    {
        $c = $this->signIn();
        $this->post("/admin/collections/{$c->id}/records", $this->base(['title' => 'First']));
        $this->post("/admin/collections/{$c->id}/records", $this->base(['title' => 'Second']));
        [$a, $b] = Record::orderBy('id')->get();

        $this->put("/admin/records/{$a->id}", $this->base(['name' => 'Renamed', 'title' => 'Renamed title']))->assertSessionHasNoErrors();
        $this->assertSame('first', $a->fresh()->slug);

        $this->put("/admin/records/{$b->id}", $this->base(['slug' => 'first']))->assertSessionHasErrors('slug');
        $this->put("/admin/records/{$b->id}", $this->base(['slug' => 'other']))->assertSessionHasNoErrors();
        $this->assertSame('other', $b->fresh()->slug);
    }

    public function test_an_external_link_needs_its_source_and_categories_must_be_leaves(): void
    {
        $c = $this->signIn();
        $root = Category::create(['title' => 'News', 'name' => 'news']);
        $leaf = Category::create(['title' => 'Urgent', 'name' => 'urgent', 'parent_id' => $root->id]);

        $this->post("/admin/collections/{$c->id}/records", $this->base(['link_mode' => 'external']))->assertSessionHasErrors('url');
        $this->post("/admin/collections/{$c->id}/records", $this->base(['categories' => [$root->id]]))->assertSessionHasErrors('categories');
        $this->assertSame(0, Record::count(), 'a refused save leaves nothing behind');

        $this->post("/admin/collections/{$c->id}/records", $this->base(['link_mode' => 'external', 'url' => 'https://example.org/x', 'categories' => [$leaf->id], 'keywords' => 'a, b']))->assertSessionHasNoErrors();
        $r = Record::firstOrFail();
        $this->assertSame(['external', [$leaf->id], ['a', 'b']], [$r->link_mode, $r->categories()->pluck('categories.id')->all(), $r->keywords()->pluck('word')->sort()->values()->all()]);
    }

    public function test_a_record_can_be_deleted_and_the_screens_need_the_permission(): void
    {
        $c = $this->signIn();
        $this->post("/admin/collections/{$c->id}/records", $this->base());
        $r = Record::firstOrFail();

        $this->delete("/admin/records/{$r->id}")->assertRedirect("/admin/collections/{$c->id}/records");
        $this->assertSame(0, Record::count());

        $this->actingAs($this->user('editor'))->get('/admin/collections')->assertForbidden();
    }

    public function test_a_record_keeps_seo_head_items_and_refuses_unsafe_ones(): void
    {
        $c = $this->signIn(); // super admin
        $row = ['tag' => 'meta', 'attrs' => 'property=og:title content=Hello', 'text' => ''];

        $this->post("/admin/collections/{$c->id}/records", $this->base(['head_items' => [$row, ['tag' => 'style', 'attrs' => '', 'text' => 'p{x:y}']]]))->assertSessionHasNoErrors();
        $this->assertSame(['meta', 'style'], array_column(Record::firstOrFail()->head_items, 'tag'));

        $this->get('/admin/records/'.Record::firstOrFail()->id.'/edit')->assertOk()->assertSee('og:title');

        $this->post("/admin/collections/{$c->id}/records", $this->base(['name' => 'Bad', 'head_items' => [['tag' => 'script', 'attrs' => 'src=javascript:x']]]))->assertSessionHasErrors('head_items');
    }

    public function test_a_collection_takes_only_a_content_page_view(): void
    {
        $c = $this->signIn();
        $page = \App\Models\ModuleView::create(['title' => 'P', 'name' => 'p', 'module_type' => 'record_page', 'html' => 'x']);
        $list = \App\Models\ModuleView::create(['title' => 'L', 'name' => 'l', 'module_type' => 'records', 'html' => 'x']);
        $form = ['title' => 'News', 'name' => 'news', 'type_key' => 'text'];

        $this->put("/admin/collections/{$c->id}", $form + ['detail_view_id' => $list->id])->assertSessionHasErrors('detail_view_id');
        $this->put("/admin/collections/{$c->id}", $form + ['detail_view_id' => $page->id])->assertSessionHasNoErrors();
        $this->assertSame($page->id, $c->fresh()->detail_view_id);
        $this->get("/admin/collections/{$c->id}/edit")->assertOk()->assertSee('[{RECORD}]');
        $this->put("/admin/collections/{$c->id}", $form)->assertSessionHasNoErrors();
        $this->assertNull($c->fresh()->detail_view_id, 'an empty choice goes back to the built-in view');
    }
}
