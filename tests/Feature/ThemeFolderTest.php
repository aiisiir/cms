<?php

namespace Tests\Feature;

use App\Models\{Category, Module, ModuleView, Page, Site, Template};
use App\Services\ThemeZip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\MakesSite;
use Tests\TestCase;
use ZipArchive;

/** Full-HTML templates and their theme folders (zip upload, name rules, the folder's life through the trash, the list screen) and the 30-day trash of views and categories. */
class ThemeFolderTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/theme-feature-'.bin2hex(random_bytes(6));
        mkdir($this->root.'/public', 0755, true);
        $this->app->usePublicPath($this->root.'/public');
        $this->site();
        $this->actingAs($this->user('superadmin'));
    }

    protected function tearDown(): void
    {
        (new ThemeZip([], $this->root))->remove($this->root);
        parent::tearDown();
    }

    private function zip(array $files): UploadedFile
    {
        $path = $this->root.'/'.bin2hex(random_bytes(4)).'.zip';
        $z = new ZipArchive;
        $z->open($path, ZipArchive::CREATE);
        foreach ($files as $name => $body) {
            $z->addFromString($name, $body);
        }
        $z->close();

        return new UploadedFile($path, 'theme.zip', 'application/zip', null, true);
    }

    private function fields(string $theme, array $extra = []): array
    {
        return ['title' => 'Full '.$theme, 'name' => 'full', 'mode' => 'document', 'html' => '<!doctype html><html><body>[{PART_main}]</body></html>', 'theme_name' => $theme] + $extra;
    }

    private function make(string $theme = 'expo', array $extra = []): Template
    {
        $this->post('/admin/templates', $this->fields($theme, $extra))->assertSessionHasNoErrors();

        return Template::where('theme_name', $theme)->latest('id')->firstOrFail();
    }

    private function folder(string $name): string
    {
        return $this->root.'/public/theme/'.$name;
    }

    public function test_a_zip_is_extracted_into_the_named_folder_and_the_skipped_files_are_reported(): void
    {
        $this->post('/admin/templates', $this->fields('expo', ['theme_zip' => $this->zip(['css/app.css' => 'a{}', 'shell.php' => '<?php echo 1;'])]))
            ->assertSessionHasNoErrors()->assertSessionHas('theme_report');

        $this->assertFileExists($this->folder('expo').'/css/app.css');
        $this->assertFileDoesNotExist($this->folder('expo').'/shell.php');
        $this->assertDatabaseHas('audit_events', ['action' => 'template.theme_zip']);
    }

    public function test_a_hostile_zip_is_refused_whole_but_the_template_is_saved_and_nothing_is_written(): void
    {
        $response = $this->post('/admin/templates', $this->fields('expo', ['theme_zip' => $this->zip(['ok.css' => 'a{}', '../evil.css' => 'a{}'])]));

        $response->assertSessionHasErrors('theme_zip');
        $this->assertNotNull(Template::where('theme_name', 'expo')->first());
        $this->assertDirectoryDoesNotExist($this->folder('expo'));
        $this->assertFileDoesNotExist($this->root.'/public/evil.css');
        $this->assertDatabaseHas('audit_events', ['action' => 'template.theme_zip_refused']);
    }

    public function test_the_traversal_setting_can_skip_only_the_bad_entry(): void
    {
        Site::query()->update(['theme_traversal' => 'skip']);

        $this->post('/admin/templates', $this->fields('expo', ['theme_zip' => $this->zip(['ok.css' => 'a{}', '../evil.css' => 'a{}'])]))->assertSessionHasNoErrors();

        $this->assertFileExists($this->folder('expo').'/ok.css');
        $this->assertFileDoesNotExist($this->folder('evil.css'));
        $this->assertFileDoesNotExist($this->root.'/public/evil.css');
    }

    public function test_the_folder_name_rules_and_sharing(): void
    {
        foreach (['Bad Name', 'UPPER', 'a--b', 'x_', '../x', 'a.b'] as $bad) {
            $this->post('/admin/templates', $this->fields($bad))->assertSessionHasErrors('theme_name');
        }
        $this->post('/admin/templates', $this->fields(''))->assertSessionHasErrors('theme_name'); // required for a full-HTML template

        $this->make('expo');
        $this->post('/admin/templates', $this->fields('expo'))->assertSessionHasErrors('theme_name'); // taken
        $this->post('/admin/templates', $this->fields('expo', ['share_theme' => 1]))->assertSessionHasNoErrors();
        $this->assertSame(2, Template::where('theme_name', 'expo')->count());
    }

    public function test_the_live_name_check(): void
    {
        $t = $this->make('expo');

        $this->getJson('/admin/templates/theme-name?name=expo')->assertOk()->assertJson(['valid' => true, 'taken_by' => $t->title]);
        $this->getJson("/admin/templates/theme-name?name=expo&except={$t->id}")->assertJson(['valid' => true, 'taken_by' => null]);
        $this->getJson('/admin/templates/theme-name?name=Bad--Name')->assertJson(['valid' => false]);
    }

    public function test_a_second_upload_must_say_merge_or_replace(): void
    {
        $t = $this->make('expo', ['theme_zip' => $this->zip(['old.css' => 'a{}', 'same.css' => 'old'])]);
        $put = fn (array $extra) => $this->put("/admin/templates/{$t->id}", $this->fields('expo', $extra));

        $put(['theme_zip' => $this->zip(['same.css' => 'new', 'added.css' => 'b{}'])])->assertSessionHasErrors('zip_mode');
        $this->assertSame('old', file_get_contents($this->folder('expo').'/same.css'));

        $put(['theme_zip' => $this->zip(['same.css' => 'new', 'added.css' => 'b{}']), 'zip_mode' => 'merge'])->assertSessionHasNoErrors();
        $this->assertSame('new', file_get_contents($this->folder('expo').'/same.css'));
        $this->assertFileExists($this->folder('expo').'/old.css');

        $put(['theme_zip' => $this->zip(['only.css' => 'c{}']), 'zip_mode' => 'replace'])->assertSessionHasNoErrors();
        $this->assertFileDoesNotExist($this->folder('expo').'/old.css');
        $this->assertFileExists($this->folder('expo').'/only.css');
    }

    public function test_renaming_moves_the_folder_when_nothing_else_needs_it(): void
    {
        $t = $this->make('expo', ['theme_zip' => $this->zip(['a.css' => 'a{}'])]);

        $this->put("/admin/templates/{$t->id}", $this->fields('expo-2'))->assertSessionHasNoErrors();

        $this->assertFileExists($this->folder('expo-2').'/a.css');
        $this->assertDirectoryDoesNotExist($this->folder('expo'));
        $this->assertSame('expo-2', $t->fresh()->theme_name);
    }

    public function test_deleting_the_last_user_renames_the_folder_and_restoring_gives_the_name_back(): void
    {
        $t = $this->make('expo', ['theme_zip' => $this->zip(['a.css' => 'a{}'])]);

        $this->delete("/admin/templates/{$t->id}")->assertRedirect();

        $this->assertNotNull(Template::onlyTrashed()->find($t->id));
        $this->assertSame('expo--orphan', Template::withTrashed()->find($t->id)->theme_name);
        $this->assertFileExists($this->folder('expo--orphan').'/a.css');
        $this->assertDirectoryDoesNotExist($this->folder('expo'));

        $this->post("/admin/trash/template/{$t->id}/restore")->assertRedirect();
        $this->assertSame('expo', $t->fresh()->theme_name);
        $this->assertFileExists($this->folder('expo').'/a.css');
    }

    public function test_a_restore_keeps_the_orphan_name_when_the_old_name_was_taken_and_a_second_delete_is_numbered(): void
    {
        $first = $this->make('expo', ['theme_zip' => $this->zip(['a.css' => 'a{}'])]);
        $this->delete("/admin/templates/{$first->id}");
        $second = $this->make('expo', ['theme_zip' => $this->zip(['b.css' => 'b{}'])]); // the name is free again

        $this->post("/admin/trash/template/{$first->id}/restore");
        $this->assertSame('expo--orphan', $first->fresh()->theme_name); // not overwritten: the admin fixes it

        $this->delete("/admin/templates/{$second->id}");
        $this->assertSame('expo--orphan-2', Template::withTrashed()->find($second->id)->theme_name);
        $this->assertFileExists($this->folder('expo--orphan-2').'/b.css');
    }

    public function test_a_shared_folder_stays_while_another_template_uses_it(): void
    {
        $a = $this->make('expo', ['theme_zip' => $this->zip(['a.css' => 'a{}'])]);
        $b = $this->make('expo', ['share_theme' => 1]);

        $this->delete("/admin/templates/{$a->id}");

        $this->assertSame('expo', Template::withTrashed()->find($a->id)->theme_name);
        $this->assertFileExists($this->folder('expo').'/a.css');
        $this->assertSame('expo', $b->fresh()->theme_name);
    }

    public function test_the_purge_deletes_the_folder_unless_an_address_is_still_written_somewhere(): void
    {
        $t = $this->make('expo', ['theme_zip' => $this->zip(['a.css' => 'a{}'])]);
        $this->delete("/admin/templates/{$t->id}");
        Template::onlyTrashed()->find($t->id)->forceDelete();
        $this->assertDirectoryDoesNotExist($this->folder('expo--orphan'));

        $kept = $this->make('keep', ['theme_zip' => $this->zip(['a.css' => 'a{}'])]);
        $this->page('about', ['content' => '<img src="/theme/keep/logo.png">', 'template_id' => null]);
        $this->delete("/admin/templates/{$kept->id}");
        $this->assertDirectoryExists($this->folder('keep'), 'a page still links into it, so it was not even renamed');
        Template::onlyTrashed()->find($kept->id)->forceDelete();
        $this->assertDirectoryExists($this->folder('keep'));
    }

    public function test_the_daily_purge_removes_an_old_trashed_template_with_its_folder(): void
    {
        $t = $this->make('expo', ['theme_zip' => $this->zip(['a.css' => 'a{}'])]);
        $this->delete("/admin/templates/{$t->id}");
        Template::withTrashed()->whereKey($t->id)->toBase()->update(['deleted_at' => now()->subDays(31)]);

        $this->artisan('cms:purge-trash')->assertSuccessful();

        $this->assertNull(Template::withTrashed()->find($t->id));
        $this->assertDirectoryDoesNotExist($this->folder('expo--orphan'));
    }

    public function test_the_folder_list_shows_templates_pages_and_stray_folders(): void
    {
        $t = $this->make('expo', ['theme_zip' => $this->zip(['a.css' => 'a{}'])]);
        $this->page('home', ['template_id' => $t->id]);
        mkdir($this->folder('leftover'), 0755, true);

        $this->get('/admin/theme-folders')->assertOk()->assertSee('expo')->assertSee($t->title)->assertSee('home')->assertSee('leftover')->assertSee('بدون قالب');
    }

    public function test_the_zip_rules_are_edited_in_the_site_settings_and_the_hard_floor_cannot_be_opened(): void
    {
        $base = ['name' => 'Test', 'default_language' => 'fa', 'is_active' => 1]; // an unticked box would switch the site off

        $this->put('/admin/settings', $base + ['theme_allowed' => 'css js php'])->assertSessionHasErrors('theme_allowed');
        $this->put('/admin/settings', $base + ['theme_allowed' => 'css, JS .png', 'theme_blocked' => 'zip', 'theme_max_zip_mb' => 5, 'theme_max_unzipped_mb' => 50, 'theme_max_files' => 100, 'theme_max_depth' => 3, 'theme_traversal' => 'skip'])->assertSessionHasNoErrors();

        $site = Site::first();
        $this->assertSame('css js png', $site->theme_allowed);
        $this->assertSame('zip', $site->theme_blocked);
        $this->assertSame([5, 50, 100, 3, 'skip'], [$site->theme_max_zip_mb, $site->theme_max_unzipped_mb, $site->theme_max_files, $site->theme_max_depth, $site->theme_traversal]);
        $this->assertSame(5 * 1048576, $site->themeRules()['max_zip']);
        $this->get('/admin/settings')->assertOk()->assertSee('آپلود زیپ قالب');
    }

    public function test_a_deleted_view_goes_to_the_trash_keeps_its_modules_and_comes_back(): void
    {
        $view = ModuleView::create(['title' => 'V', 'name' => 'v', 'html' => '<p>x</p>']);
        $module = $this->module('M', ['view_id' => $view->id]);

        $this->delete("/admin/views/{$view->id}")->assertRedirect();

        $this->assertNotNull(ModuleView::onlyTrashed()->find($view->id));
        $this->assertSame($view->id, $module->fresh()->view_id, 'the module keeps pointing at it');
        $this->assertNull($module->fresh()->view, 'but prints the default view meanwhile');
        $this->get('/admin/trash')->assertOk()->assertSee('نماها');

        $this->post("/admin/trash/view/{$view->id}/restore")->assertRedirect();
        $this->assertSame($view->id, $module->fresh()->view->id);

        $this->delete("/admin/views/{$view->id}");
        ModuleView::onlyTrashed()->find($view->id)->forceDelete();
        $this->assertNull($module->fresh()->view_id, 'the purge sets the module back to the default view');
    }

    public function test_a_deleted_category_goes_to_the_trash_and_comes_back(): void
    {
        $root = Category::create(['title' => 'Root', 'name' => 'root']);
        $leaf = Category::create(['title' => 'Leaf', 'name' => 'leaf', 'parent_id' => $root->id]);

        $this->delete("/admin/categories/{$leaf->id}")->assertRedirect();
        $this->assertNotNull(Category::onlyTrashed()->find($leaf->id));
        $this->get('/admin/trash')->assertOk()->assertSee('دسته‌بندی‌ها');

        $this->post("/admin/trash/category/{$leaf->id}/restore")->assertRedirect();
        $this->assertNotNull(Category::find($leaf->id));

        $this->delete("/admin/categories/{$leaf->id}");
        $this->delete("/admin/categories/{$root->id}")->assertRedirect();
        $this->post("/admin/trash/category/{$leaf->id}/restore"); // its parent is still in the trash: it returns at the top
        $this->assertNull(Category::find($leaf->id)->parent_id);
    }

    public function test_only_full_html_pages_may_use_style_attributes_and_scripts_still_need_the_nonce(): void
    {
        $doc = $this->template('<!doctype html><html><body><p style="color:red">[{PART_a}]</p></body></html>', 'doc');
        $doc->update(['mode' => 'document', 'theme_name' => 'doc']);
        $this->page('full', ['status' => 'published', 'template_id' => $doc->id]);
        $this->page('plain', ['status' => 'published', 'template_id' => $this->template('<main>[{PART_a}]</main>', 'plain')->id]);

        $csp = $this->get('/fa/full')->assertOk()->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("style-src-attr 'unsafe-inline'", $csp);
        $this->assertMatchesRegularExpression("~script-src 'self' 'nonce-[^']+'(;|$)~", $csp);
        $this->assertStringNotContainsString('style-src-attr', $this->get('/fa/plain')->assertOk()->headers->get('Content-Security-Policy'));
    }
}
