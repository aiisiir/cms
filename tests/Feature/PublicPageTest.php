<?php

namespace Tests\Feature;

use App\Models\{Category, Module, ModuleView, Page, Record};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** End to end: template + parts + modules + views -> the HTML a visitor gets, with CSP nonce and headers. */
class PublicPageTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    private function published(string $slug, array $attrs = []): Page
    {
        return $this->page($slug, ['status' => 'published', ...$attrs]);
    }

    private function news(string $title = 'Hello <b>world</b>'): int
    {
        $c = $this->category('news-'.uniqid())->id;
        $this->makeRecord($c, ['name' => 'n', 'title' => $title, 'summary' => 'Sum', 'status' => 'published', 'url' => 'https://example.org/about', 'link_mode' => 'external']);

        return $c;
    }

    public function test_modules_render_into_their_part_and_titles_are_escaped(): void
    {
        $this->site();
        $page = $this->published('home', ['template_id' => $this->template('<main>[{PART_hero}]</main><i>[{PART_side}]</i>')->id]);
        $this->place($page, $this->module('Latest', ['category' => $this->news()]), 'hero');

        $res = $this->get('/fa/home');

        $res->assertOk()->assertSee('<html lang="fa" dir="rtl">', false);
        // Whitespace between tags is not behaviour; the module must sit inside <main>, where the part was.
        $this->assertMatchesRegularExpression('~<main>\s*<section class="cms-module cms-records" id="module-\d+">~', $res->getContent());
        $res->assertSee('Hello &lt;b&gt;world&lt;/b&gt;', false)->assertDontSee('Hello <b>world</b>', false);
        $res->assertSee('<a href="https://example.org/about" target="_blank" rel="noopener noreferrer">', false);
        $res->assertSee('<h2 class="cms-module-title">Latest</h2>', false);
        $res->assertSee('<i></i>', false); // part without modules prints nothing
    }

    public function test_the_root_url_serves_the_home_page_and_slash_redirects_to_the_default_language(): void
    {
        $this->site();
        $this->published('start', ['is_home' => true, 'template_id' => $this->template('<p>HOME</p>')->id]);

        $this->get('/fa')->assertOk()->assertSee('<p>HOME</p>', false);
        $this->get('/')->assertRedirect('/fa')->assertStatus(301);
        $this->get('/fa/start')->assertRedirect('/fa')->assertStatus(301); // one page, one address
    }

    public function test_a_language_has_at_most_one_home_page_and_the_flag_moves_atomically(): void
    {
        $this->site();
        $a = $this->published('a', ['is_home' => true]);
        $b = $this->published('b');
        $b->makeHome();

        $this->assertSame([false, true], [$a->fresh()->is_home, $b->fresh()->is_home]);
        $this->expectException(\Illuminate\Database\QueryException::class);
        $this->page('c', ['is_home' => true]); // the database refuses a second home page
    }

    public function test_hidden_disabled_draft_templateless_and_foreign_language_pages_are_not_served(): void
    {
        $this->site();
        $t = $this->template('[{PART_a}]')->id;
        $page = $this->published('home', ['template_id' => $t]);
        $this->place($page, $this->module('Gone part', ['category' => $this->news('X1')]), 'removed');
        $this->place($page, $this->module('Disabled', ['category' => $this->news('X2'), 'is_enabled' => false]), 'a');

        $this->get('/fa/home')->assertOk()->assertDontSee('Gone part')->assertDontSee('Disabled');

        $this->page('draft', ['template_id' => $t]); // status draft
        $this->get('/fa/draft')->assertNotFound();
        $this->published('bare', ['content' => '<p>raw page</p>']); // no template: the raw layout
        $this->get('/fa/bare')->assertOk()->assertSee('<main><p>raw page</p></main>', false)->assertSee('<title>bare</title>', false);
        $this->get('/en/home')->assertNotFound();
        $this->get('/fa/nothing')->assertNotFound();
    }

    /** The text of the css/js bundle a page links, fetched like a browser would. */
    private function bundle(string $html, string $ext): string
    {
        preg_match('~/assets/[a-f0-9]{32}\.'.$ext.'~', $html, $m) || $this->fail("no {$ext} bundle linked");
        $res = $this->get($m[0])->assertOk();
        $this->assertStringContainsString('immutable', $res->headers->get('Cache-Control'));

        return file_get_contents($res->baseResponse->getFile()->getPathname());
    }

    public function test_template_code_gets_the_request_nonce_and_the_csp_header_matches(): void
    {
        $this->site();
        $t = $this->template('<script>var a=1</script><style>p{}</style>[{PART_a}]');
        $t->update(['css' => 'body{margin:0}', 'js' => 'var t=1', 'head_items' => [
            ['tag' => 'link', 'attrs' => ['rel' => 'stylesheet', 'href' => 'https://fonts.test/a.css']],
            ['tag' => 'script', 'attrs' => ['src' => 'https://cdn.test/a.js', 'defer' => true]],
        ]]);
        $this->published('home', ['template_id' => $t->id]);

        $res = $this->get('/fa/home')->assertOk();
        preg_match("/script-src 'self' 'nonce-([^']+)'/", $res->headers->get('Content-Security-Policy'), $m);
        $nonce = $m[1];

        $html = $res->getContent();
        $this->assertNotEmpty($nonce);
        foreach (['<script nonce="'.$nonce.'">var a=1', '<style nonce="'.$nonce.'">p{}', '<script src="https://cdn.test/a.js" defer nonce="'.$nonce.'"', '<link rel="stylesheet" href="https://fonts.test/a.css">'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertStringContainsString('body{margin:0}', $this->bundle($html, 'css'));
        $this->assertStringContainsString('var t=1', $this->bundle($html, 'js'));
        $this->assertStringNotContainsString('body{margin:0}', $html, 'template css is a file, not inline');
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $res->headers->get('Content-Security-Policy'));
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_a_document_mode_template_is_printed_as_written_with_only_the_views_css_and_js_added(): void
    {
        $this->site();
        $t = $this->template('<!doctype html><html lang="fa"><head><title>mine</title><meta property="og:title" content="mine"></head><body><main>[{PART_a}]</main></body></html>');
        $t->update(['mode' => 'document', 'css' => 'p{color:red}', 'js' => 'var t=1', 'head_items' => [['tag' => 'meta', 'attrs' => ['name' => 'robots', 'content' => 'index']]]]);
        $view = ModuleView::create(['title' => 'V', 'name' => 'v', 'html' => '<p>hi</p>', 'css' => '.v{x:1}', 'js' => 'var v=1']);
        $page = $this->published('home', ['template_id' => $t->id, 'title' => 'Page title']);
        $this->place($page, $this->module('M', ['view_id' => $view->id]), 'a');

        $html = $this->get('/fa/home')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '<!doctype html>'));
        $this->assertStringContainsString('<title>mine</title>', $html);
        $this->assertStringNotContainsString('Page title', $html);
        $this->assertStringNotContainsString('robots', $html);
        $this->assertStringNotContainsString('p{color:red}', $html);
        $this->assertMatchesRegularExpression('~<link rel="stylesheet" href="/assets/[a-f0-9]{32}\.css">\n</head>~', $html);
        $this->assertMatchesRegularExpression('~<script nonce="[^"]+" src="/assets/[a-f0-9]{32}\.js" defer></script>\n</body>~', $html);
        $this->assertSame('.v{x:1}', $this->bundle($html, 'css'));
        $this->assertSame('var v=1', $this->bundle($html, 'js'));
    }

    public function test_page_head_items_override_the_templates_with_the_same_identity_and_add_the_rest(): void
    {
        $this->site();
        $t = $this->template('[{PART_a}]');
        $t->update(['head_items' => [
            ['tag' => 'meta', 'attrs' => ['name' => 'robots', 'content' => 'noindex']],
            ['tag' => 'meta', 'attrs' => ['name' => 'author', 'content' => 'Expo']],
            ['tag' => 'style', 'text' => 'b{x:1}'],
        ]]);
        $this->published('home', ['template_id' => $t->id, 'head_items' => [
            ['tag' => 'meta', 'attrs' => ['name' => 'robots', 'content' => 'index']],
            ['tag' => 'link', 'attrs' => ['rel' => 'canonical', 'href' => '/fa']],
            ['tag' => 'jsonld', 'text' => '{"@type":"Organization","name":"</script>"}'],
        ]]);

        $html = $this->get('/fa/home')->assertOk()->getContent();

        $this->assertStringContainsString('<meta name="robots" content="index">', $html);
        $this->assertStringNotContainsString('noindex', $html);
        $this->assertStringContainsString('<meta name="author" content="Expo">', $html);
        $this->assertStringContainsString('b{x:1}', $html);
        $this->assertStringContainsString('<link rel="canonical" href="/fa">', $html);
        $this->assertStringContainsString('"name":"\u003C/script\u003E"', $html);
        $this->assertSame(1, substr_count($html, '</script>'), 'the JSON-LD text cannot close its own tag');
    }

    public function test_a_title_head_item_wins_over_the_page_title(): void
    {
        $this->site();
        $t = $this->template('[{PART_a}]');
        $t->update(['head_items' => [['tag' => 'title', 'text' => 'Site title']]]);
        $this->published('home', ['template_id' => $t->id, 'title' => 'Page title']);

        $this->get('/fa/home')->assertSee('<title>Site title</title>', false);
    }

    public function test_every_request_gets_a_new_nonce(): void
    {
        $this->site();
        $this->published('home', ['template_id' => $this->template('<script>1</script>')->id]);

        $nonces = array_map(function () {
            preg_match('/nonce-([^\']+)/', $this->get('/fa/home')->headers->get('Content-Security-Policy'), $m);

            return $m[1];
        }, [1, 2]);

        $this->assertNotSame($nonces[0], $nonces[1]);
    }

    public function test_a_custom_view_can_loop_test_conditions_use_flags_dates_and_json(): void
    {
        $this->site();
        $c = $this->news('One');
        $this->makeRecord($c, ['name' => 'n', 'title' => 'Two', 'status' => 'published', 'position' => 1]);
        $view = ModuleView::create(['title' => 'Custom', 'name' => 'custom', 'module_type' => 'news', 'css' => '.x{color:red}', 'js' => 'console.log(1)', 'html' => '{{#records}}<i class="{{#is_first}}first{{/is_first}}{{#is_odd}} odd{{/is_odd}}">{{position}}:{{record_title}}{{#date}}|{{jalali}}{{/date}}</i>{{/records}}{{^has_records}}EMPTY{{/has_records}}<script type="application/json" id="d">{{{json}}}</script>']);
        $page = $this->published('home', ['template_id' => $this->template('[{PART_a}]')->id]);
        $this->place($page, $this->module('M', ['category' => $c, 'view_id' => $view->id, 'show_date' => true]), 'a');
        $this->place($page, $this->module('M2', ['category' => $c, 'view_id' => $view->id]), 'a', 1);

        $res = $this->get('/fa/home')->assertOk();
        $res->assertSee('<i class="first odd">1:One|', false)->assertSee('<i class="">2:Two</i>', false)->assertDontSee('EMPTY');
        $this->assertSame(1, substr_count($this->bundle($res->getContent(), 'css'), '.x{color:red}'), 'a shared view adds its css once');
        $this->assertSame(1, substr_count($this->bundle($res->getContent(), 'js'), 'console.log(1)'));
        $this->assertStringContainsString('"has_records":true', $res->getContent());
    }

    public function test_a_broken_view_leaves_that_module_out_but_not_the_page(): void
    {
        $this->site();
        $bad = ModuleView::create(['title' => 'Bad', 'name' => 'bad', 'html' => '{{#records}}unclosed {{> missing}}']);
        $page = $this->published('home', ['template_id' => $this->template('<p>[{PART_a}]</p><p>[{PART_b}]</p>')->id]);
        $this->place($page, $this->module('Broken', ['view_id' => $bad->id]), 'a');
        $this->place($page, $this->module('Fine', ['category' => $this->news('Still here')]), 'b');

        $this->get('/fa/home')->assertOk()->assertSee('Still here')->assertDontSee('unclosed');
    }

    public function test_the_richtext_module_prints_sanitised_content_unescaped(): void
    {
        $this->site();
        $c = $this->category('about')->id;
        $this->makeRecord($c, ['type' => 'richtext', 'name' => 'n', 'title' => 'About', 'status' => 'published', 'content' => '<p>Hi <strong>there</strong></p><script>alert(1)</script>']);
        $page = $this->published('home', ['template_id' => $this->template('[{PART_a}]')->id]);
        $this->place($page, $this->module('T', ['type_key' => 'richtext', 'category' => $c]), 'a');

        $this->get('/fa/home')->assertOk()->assertSee('<p>Hi <strong>there</strong></p>', false)->assertDontSee('alert(1)');
    }

    public function test_public_pages_start_no_session_and_set_no_cookie(): void
    {
        $this->site();
        $this->published('home', ['template_id' => $this->template('x')->id]);

        $this->get('/fa/home')->assertOk()->assertCookieMissing(config('session.cookie'));
        $this->assertDatabaseCount('sessions', 0);
    }

    public function test_the_page_title_falls_back_to_the_name(): void
    {
        $this->site();
        $this->published('a', ['title' => null, 'name' => 'Internal name']);
        $this->get('/fa/a')->assertOk()->assertSee('<title>Internal name</title>', false);
    }

    public function test_the_asset_route_serves_only_existing_hash_named_bundles(): void
    {
        $this->get('/assets/'.str_repeat('a', 32).'.css')->assertNotFound();
        $this->get('/assets/../../.env')->assertNotFound();
        $this->get('/assets/'.str_repeat('a', 32).'.php')->assertNotFound();
    }

    /** @return array{0: Page, 1: Category, 2: Record, 3: Module} a page "news" whose module "List" reads the category news; the record "opening" is in it */
    private function contentPage(array $record = []): array
    {
        $this->site();
        $c = $this->category('news');
        $page = $this->published('news', ['template_id' => $this->template('<nav>[{PART_top}]</nav><main>[{RECORD}][{ARCHIVE}]</main><footer>[{PART_bottom}]</footer>')->id]);
        $list = $this->module('List', ['category' => $c->id, 'archive_enabled' => true, 'archive_per_page' => 2]);
        $this->place($page, $list, 'top');
        $this->place($page, $this->module('Other', ['category' => $this->category('misc')->id]), 'bottom');
        $r = $this->makeRecord($c->id, $record + ['language' => 'fa', 'name' => 'opening', 'title' => 'Opening', 'slug' => 'opening', 'status' => 'published', 'content' => '<p>Body</p>[{MODULE_999}]']);

        return [$page, $c, $r, $list];
    }

    public function test_a_content_page_prints_the_record_where_the_template_says_and_nowhere_else(): void
    {
        [, , , $list] = $this->contentPage(['head_items' => [['tag' => 'meta', 'attrs' => ['property' => 'og:title', 'content' => 'OG']]]]);

        $html = $this->get("/fa/news/content/{$list->id}/opening")->assertOk()->getContent();
        $this->assertStringContainsString('<h1>Opening</h1>', $html);
        $this->assertStringContainsString('<p>Body</p>', $html);
        $this->assertStringNotContainsString('[{', $html, 'no placeholder is left, and [{MODULE_x}] inside a record is dropped');
        $this->assertStringContainsString('<title>Opening</title>', $html);
        $this->assertStringContainsString('<meta property="og:title" content="OG">', $html);
        $this->assertStringContainsString('cms-record-list', $html, 'the modules of the template parts still render');

        $this->get('/fa/news')->assertOk()->assertDontSee('cms-record-page');
    }

    public function test_the_modules_own_content_and_print_views_arrange_the_record(): void
    {
        [, , $r, $list] = $this->contentPage();
        $content = ModuleView::create(['title' => 'D', 'name' => 'd', 'kind' => 'content', 'html' => '<section>{{record.record_name}}|{{record.date.jalali}}|{{page.slug}}|{{module.id}}</section>', 'css' => '.d{x:1}']);
        $print = ModuleView::create(['title' => 'P', 'name' => 'p', 'kind' => 'print', 'html' => '<aside>{{record.record_title}}</aside>']);
        $list->update(['content_view_id' => $content->id, 'print_view_id' => $print->id]);

        $html = $this->get("/fa/news/content/{$list->id}/opening")->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~<section>opening\|\d{4}/\d\d/\d\d\|news\|'.$list->id.'</section>~', $html);
        $this->assertSame('.d{x:1}', $this->bundle($html, 'css'));

        $printed = $this->get("/fa/news/print/{$list->id}/opening")->assertOk()->getContent();
        $this->assertStringContainsString('<aside>Opening</aside>', $printed);
        $this->assertStringContainsString('<meta name="robots" content="noindex">', $printed);
        $this->assertStringNotContainsString('<nav>', $printed, 'the print page has no template around it');
    }

    public function test_only_published_detail_records_the_named_module_would_list_have_a_content_page(): void
    {
        [$page, $c, , $list] = $this->contentPage();
        $this->makeRecord($c->id, ['language' => 'fa', 'name' => 'd', 'slug' => 'draft', 'status' => 'draft']);
        $this->makeRecord($c->id, ['language' => 'fa', 'name' => 'e', 'slug' => 'ext', 'status' => 'published', 'link_mode' => 'external', 'url' => 'https://x.test']);
        // A record of another type is never shown by this module; neither is one outside the module's category.
        $this->makeRecord($c->id, ['type' => 'link', 'language' => 'fa', 'name' => 't', 'slug' => 'foreign', 'status' => 'published']);
        $this->makeRecord($this->category('other')->id, ['language' => 'fa', 'name' => 'o', 'slug' => 'othercat', 'status' => 'published']);
        $this->published('empty', ['template_id' => $page->template_id]);

        $m = $list->id;
        foreach (['/fa/news/content/'.$m.'/draft', '/fa/news/content/'.$m.'/ext', '/fa/news/content/'.$m.'/foreign', '/fa/news/content/'.$m.'/othercat', '/fa/news/content/'.$m.'/missing', '/fa/empty/content/'.$m.'/opening', '/en/news/content/'.$m.'/opening', '/fa/nothing/content/'.$m.'/opening', '/fa/news/content/999/opening', '/fa/news/print/'.$m.'/draft', '/fa/news/print/'.$m.'/foreign'] as $url) {
            $this->get($url)->assertNotFound();
        }
    }

    public function test_the_archive_pages_the_records_and_answers_404_outside_the_range_or_when_off(): void
    {
        [, $c, , $list] = $this->contentPage();
        foreach (['R2', 'R3', 'R4', 'R5'] as $i => $t) {
            $this->makeRecord($c->id, ['language' => 'fa', 'name' => $t, 'title' => $t, 'status' => 'published', 'position' => $i + 1]);
        }
        $url = "/fa/news/archive/{$list->id}";

        // The page's other parts (the list module in "top") show every record, so look only inside the archive list.
        $items = fn (string $html) => \Illuminate\Support\Str::between($html, 'data-archive-list', '</ul>');
        $first = $this->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('Opening', $items($first));
        $this->assertStringContainsString('R2', $items($first));
        $this->assertStringNotContainsString('R3', $items($first), '2 records per page');
        $this->assertStringContainsString('href="'.$url.'?page=2"', $first);
        $third = $items($this->get($url.'?page=3')->assertOk()->getContent());
        $this->assertStringContainsString('R5', $third);
        $this->assertStringNotContainsString('R3', $third);
        foreach (['?page=4', '?page=0', '?page=x'] as $bad) {
            $this->get($url.$bad)->assertNotFound();
        }

        $other = \App\Models\Module::where('title', 'Other')->firstOrFail();
        $this->get("/fa/news/archive/{$other->id}")->assertNotFound();
        $this->get('/fa/empty/archive/'.$list->id)->assertNotFound();
    }

    public function test_a_lazy_archive_adds_the_script_and_a_custom_archive_view_gets_the_pagination(): void
    {
        [, , , $list] = $this->contentPage();
        $view = ModuleView::create(['title' => 'A', 'name' => 'a', 'kind' => 'archive', 'html' => '{{pagination.current}}/{{pagination.last}}/{{pagination.per_page}}/{{#pagination.is_lazy}}lazy{{/pagination.is_lazy}}']);
        $list->update(['archive_mode' => 'lazy', 'archive_view_id' => $view->id]);

        $html = $this->get("/fa/news/archive/{$list->id}")->assertOk()->getContent();
        $this->assertStringContainsString('1/1/2/lazy', $html);
        $this->assertStringContainsString('IntersectionObserver', $this->bundle($html, 'js'));
    }

    public function test_content_and_archive_pages_use_their_own_template_and_parts_once_independent_else_the_home_layout(): void
    {
        [$page, , , $list] = $this->contentPage();
        $own = $this->template('<aside>OWN</aside>[{PART_side}]<main>[{RECORD}][{ARCHIVE}]</main>', 'own');
        $side = $this->module('Side', ['category' => $this->category('news')->id]);

        // Not independent: the home layout (parts top/bottom of the page's template) frames them.
        $this->get("/fa/news/content/{$list->id}/opening")->assertOk()->assertSee('<nav>', false)->assertDontSee('OWN');

        $page->update(['content_template_id' => $own->id, 'archive_template_id' => $own->id]);
        $this->place($page, $side, 'side')->update(['variant' => 'content']);

        $content = $this->get("/fa/news/content/{$list->id}/opening")->assertOk()->getContent();
        $this->assertStringContainsString('<aside>OWN</aside>', $content);
        $this->assertStringContainsString('Side', $content, 'its own parts show the modules placed for the content layout');
        $this->assertStringNotContainsString('<nav>', $content);

        $archive = $this->get("/fa/news/archive/{$list->id}")->assertOk()->getContent();
        $this->assertStringContainsString('<aside>OWN</aside>', $archive);
        $this->assertStringNotContainsString('Side', $archive, 'the archive layout has no placements of its own yet');
        $this->get('/fa/news')->assertOk()->assertSee('<nav>', false)->assertDontSee('OWN');
    }
}
