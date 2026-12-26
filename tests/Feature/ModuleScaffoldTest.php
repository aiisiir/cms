<?php

namespace Tests\Feature;

use App\Models\{Category, Module, ModuleView};
use App\Services\ModuleScaffold;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** A new module gets the type's shared default view and its own category ("<page> - <module>"), the gear popup edits the view's code, the layout shows a "+" for records. */
class ModuleScaffoldTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site();
        $this->actingAs($this->user('superadmin'));
    }

    public function test_a_module_made_on_a_page_gets_a_view_and_a_category_named_after_page_and_module(): void
    {
        $page = $this->page('home', ['title' => 'صفحه اصلی', 'template_id' => $this->template()->id]);

        $this->post("/admin/pages/{$page->id}/layout", ['type_key' => 'news', 'part_key' => 'hero'])->assertSessionHasNoErrors();
        $this->post("/admin/pages/{$page->id}/layout", ['type_key' => 'news', 'part_key' => 'hero'])->assertSessionHasNoErrors();

        $module = Module::orderBy('id')->first();
        $this->assertSame('نمای پیش‌فرض – اخبار', $module->view->title);
        $this->assertSame(\App\Rendering\ModuleInspector::HTML, $module->view->html);
        $leaf = $module->categories()->first();
        $this->assertSame('صفحه اصلی - اخبار', $leaf->title);
        $this->assertSame('صفحه اصلی', Category::find($leaf->parent_id)->title);
        $this->assertSame(1, Category::whereNull('parent_id')->where('title', 'صفحه اصلی')->count()); // the page's root is made once and reused
        $this->assertSame(1, ModuleView::count()); // two modules, ONE shared default view
        $this->assertSame(Module::orderBy('id')->first()->view_id, Module::orderByDesc('id')->first()->view_id);
    }

    public function test_a_module_made_in_the_modules_screen_gets_them_without_a_page_and_keeps_what_the_creator_chose(): void
    {
        $this->post('/admin/modules', ['type_key' => 'news', 'title' => 'Latest'])->assertSessionHasNoErrors();
        $m = Module::firstOrFail();
        $this->assertSame('نمای پیش‌فرض – اخبار', $m->view->title);
        $this->assertSame('Latest', $m->categories()->first()->title);
        $this->assertNull($m->categories()->first()->parent_id);

        $view = $this->typeView('news');
        $this->post('/admin/modules', ['type_key' => 'news', 'title' => 'Mine', 'view_id' => $view->id])->assertSessionHasNoErrors();
        $this->assertSame($view->id, Module::where('title', 'Mine')->value('view_id')); // its own choice stays
    }

    public function test_the_gear_popup_writes_the_view_code_and_a_preset_is_refused(): void
    {
        $page = $this->page('home', ['title' => 'Home', 'template_id' => $this->template()->id]);
        $this->post("/admin/pages/{$page->id}/layout", ['type_key' => 'news', 'part_key' => 'hero']);
        $module = Module::firstOrFail();

        $this->put("/admin/modules/{$module->id}/quick", ['view_html' => '<b>{{module.title}}</b>', 'view_css' => 'b{color:red}', 'view_js' => ''])->assertSessionHasNoErrors();
        $view = $module->view->fresh();
        $this->assertSame('<b>{{module.title}}</b>', $view->html);
        $this->assertSame('b{color:red}', $view->css);
        $this->assertNull($view->js);

        $this->put("/admin/modules/{$module->id}/quick", ['view_html' => ''])->assertSessionHasErrors('view_html');
        $view->update(['is_preset' => true]);
        $this->put("/admin/modules/{$module->id}/quick", ['view_html' => 'x'])->assertSessionHasErrors('view_html');
    }

    public function test_own_view_gives_one_module_a_private_copy_and_leaves_the_others_alone(): void
    {
        $page = $this->page('home', ['title' => 'Home', 'template_id' => $this->template()->id]);
        $this->post("/admin/pages/{$page->id}/layout", ['type_key' => 'news', 'part_key' => 'hero']);
        $this->post("/admin/pages/{$page->id}/layout", ['type_key' => 'news', 'part_key' => 'hero']);
        [$a, $b] = [Module::orderBy('id')->first(), Module::orderByDesc('id')->first()];
        $shared = $a->view_id;

        $this->put("/admin/modules/{$b->id}/quick", ['own_view' => 1, 'own_name' => 'My box', 'own_html' => '<i>mine</i>'])->assertSessionHasNoErrors();
        $this->assertNotSame($shared, $b->fresh()->view_id);
        $this->assertSame('<i>mine</i>', $b->fresh()->view->html);
        $this->assertSame('My box', $b->fresh()->view->title);
        $this->assertSame($shared, $a->fresh()->view_id);
        $this->assertSame(\App\Rendering\ModuleInspector::HTML, $a->fresh()->view->html); // the shared one is untouched
    }

    public function test_the_default_view_prints_a_box_with_the_modules_names_and_a_complete_test_record(): void
    {
        $page = $this->page('home', ['title' => 'Home', 'status' => 'published', 'template_id' => $this->template('<main>[{PART_hero}]</main>')->id]);
        $this->post("/admin/pages/{$page->id}/layout", ['type_key' => 'news', 'part_key' => 'hero']);

        $html = $this->get('/fa/home')->assertOk()->getContent();
        $this->assertStringContainsString('<details class="cms-inspect"', $html);
        $this->assertStringContainsString('part: hero', $html);
        $this->assertStringContainsString('Home - اخبار', $html); // the category's path
        foreach (['sample_record', 'عنوان تستی رکورد', 'test-video.mp4', 'test-audio.mp3', 'test-catalog.pdf', 'has_featured', 'jalali_month_name'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
    }

    public function test_the_layout_offers_a_plus_that_opens_a_new_record_in_the_modules_categories(): void
    {
        $page = $this->page('home', ['title' => 'Home', 'template_id' => $this->template()->id]);
        $this->post("/admin/pages/{$page->id}/layout", ['type_key' => 'news', 'part_key' => 'hero']);
        $catId = Module::firstOrFail()->categories()->value('categories.id');

        $this->get("/admin/pages/{$page->id}/layout")->assertOk()->assertSee('درج رکورد برای این ماژول')->assertSee('/admin/records/news/create?categories%5B0%5D='.$catId, false);
        $this->get("/admin/records/news/create?categories[]={$catId}")->assertOk()->assertViewHas('categoryIds', [$catId]);
    }

    public function test_the_page_tree_name_opens_the_layout_and_the_parameters_view_is_one_compact_json(): void
    {
        $page = $this->page('home', ['title' => 'Home', 'template_id' => $this->template()->id]);
        $this->get('/admin')->assertOk()->assertSee('href="'.route('admin.pages.layout', $page).'" title="Home"', false);

        $html = \App\Rendering\ModuleInspector::html(['module' => ['id' => 3, 'title' => 'T', 'type' => 'news', 'part' => 'hero', 'categories' => [['path' => 'A / B']]], 'records' => [['record_title' => 'First']]]);
        $this->assertStringContainsString(e('"records":[{"record_title":"First"}]'), $html);
        $this->assertStringContainsString('A / B', $html);
        $this->assertSame(1, substr_count($html, '<pre>')); // one box, one JSON
    }
}
