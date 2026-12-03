<?php

namespace Tests\Feature;

use App\Models\{Category, Record, Role, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** The panel's record forms (one list per record type). */
class RecordAdminTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    private function signIn(): string
    {
        $this->site();
        $role = Role::create(['key' => 'superadmin', 'name' => 'Super admin']);
        $this->actingAs(User::create(['name' => 'Ali', 'email' => 'a@example.test', 'password' => 'secret-pass-123', 'role_id' => $role->id, 'is_active' => true]));

        return 'news';
    }

    private function base(array $extra = []): array
    {
        return $extra + ['name' => 'Opening', 'language' => 'fa', 'status' => 'published', 'link_mode' => 'detail']; // the caller's keys win
    }

    public function test_each_type_has_its_own_list_and_an_unknown_type_is_not_found(): void
    {
        $this->signIn();
        $this->post('/admin/records/link', $this->base(['name' => 'Partner', 'url' => 'https://partner.test']))->assertSessionHasNoErrors();
        $this->post('/admin/records/news', $this->base(['name' => 'Story']))->assertSessionHasNoErrors();

        $this->assertSame(['link', 'news'], Record::orderBy('type')->pluck('type')->all());
        $this->get('/admin/records/link')->assertOk()->assertSee('<td>Partner</td>', false)->assertDontSee('<td>Story</td>', false); // (the flash message after saving names the last record)
        $this->get('/admin/records/nothing')->assertNotFound();
        $this->post('/admin/records/nothing', $this->base())->assertNotFound();
    }

    public function test_a_record_is_created_with_slug_jalali_date_and_the_display_timezone(): void
    {
        $c = $this->signIn();

        $this->post("/admin/records/{$c}", $this->base(['title' => 'Grand Opening', 'record_date' => '2026-03-21T00:30']))->assertSessionHasNoErrors();

        $r = Record::firstOrFail();
        $this->assertSame(['grand-opening', '2026-03-20 21:00:00', '1405/01/01'], [$r->slug, $r->record_date->utc()->format('Y-m-d H:i:s'), $r->record_date_jalali]);
        $this->get("/admin/records/{$r->id}/edit")->assertOk()->assertSee('value="2026-03-21T00:30"', false);
    }

    public function test_the_title_is_optional_and_a_second_record_with_the_same_slug_gets_its_id(): void
    {
        $c = $this->signIn();
        $this->post("/admin/records/{$c}", $this->base());
        $this->post("/admin/records/{$c}", $this->base());

        [$a, $b] = Record::orderBy('id')->get();
        $this->assertNull($a->title);
        $this->assertSame(['opening', 'opening-'.$b->id], [$a->slug, $b->slug]);
    }

    public function test_editing_keeps_the_published_slug_unless_it_is_changed_on_purpose_and_it_must_stay_unique(): void
    {
        $c = $this->signIn();
        $this->post("/admin/records/{$c}", $this->base(['title' => 'First']));
        $this->post("/admin/records/{$c}", $this->base(['title' => 'Second']));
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

        $this->post("/admin/records/{$c}", $this->base(['link_mode' => 'external']))->assertSessionHasErrors('url');
        $this->post("/admin/records/{$c}", $this->base(['categories' => [$root->id]]))->assertSessionHasErrors('categories');
        $this->assertSame(0, Record::count(), 'a refused save leaves nothing behind');

        $this->post("/admin/records/{$c}", $this->base(['link_mode' => 'external', 'url' => 'https://example.org/x', 'categories' => [$leaf->id], 'keywords' => 'a, b']))->assertSessionHasNoErrors();
        $r = Record::firstOrFail();
        $this->assertSame(['external', [$leaf->id], ['a', 'b']], [$r->link_mode, $r->categories()->pluck('categories.id')->all(), $r->keywords()->pluck('word')->sort()->values()->all()]);
    }

    public function test_a_record_can_be_deleted_and_the_screens_need_the_permission(): void
    {
        $c = $this->signIn();
        $this->post("/admin/records/{$c}", $this->base());
        $r = Record::firstOrFail();

        $this->delete("/admin/records/{$r->id}")->assertRedirect("/admin/records/{$c}");
        $this->assertSame(0, Record::count());

        $this->actingAs($this->user('editor'))->get('/admin/records/news')->assertForbidden();
    }

    public function test_a_link_record_needs_an_address_and_always_goes_there(): void
    {
        $this->signIn();
        $this->post('/admin/records/link', $this->base(['name' => 'Partner']))->assertSessionHasErrors('url');
        $this->post('/admin/records/link', $this->base(['name' => 'Partner', 'url' => 'https://partner.test']));

        $this->assertSame('external', Record::firstOrFail()->link_mode);
        $this->get('/admin/records/link/create')->assertOk()->assertDontSee('name="content"', false)->assertDontSee('name="link_mode"', false);
    }

    public function test_a_new_record_form_starts_published_and_saving_returns_to_an_empty_form(): void
    {
        $this->signIn();
        $this->get('/admin/records/news/create')->assertOk()->assertSee('<option value="published" selected', false);
        $this->post('/admin/records/news', $this->base(['name' => 'Story']))->assertRedirect('/admin/records/news/create');
    }
}
