<?php

namespace Tests\Feature;

use App\Models\{Category, Module, Record};
use App\Rendering\PageRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** [{MODULE_id}] inside content: a module shown inside another module's text. */
class EmbeddingTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    /** A richtext module whose single record holds $html. */
    private function text(string $title, string $html = ''): Module
    {
        // Every text module reads its own record: a leaf category of its own keeps the richtext modules apart.
        $cat = Category::create(['title' => $title, 'name' => 'c'.uniqid()]);
        Record::create(['type' => 'richtext', 'name' => $title, 'status' => 'published', 'content' => $html])->syncCategories([$cat->id]);
        $module = Module::create(['type_key' => 'richtext', 'title' => $title, 'show_title' => false, 'view_id' => $this->typeView('richtext')->id]);
        $module->syncCategories([$cat->id]);

        return $module;
    }

    private function setText(Module $m, string $html): void
    {
        Record::whereHas('categories', fn ($q) => $q->whereIn('categories.id', $m->categories()->pluck('categories.id')))->update(['content' => $html]);
    }

    private function render(Module $module): array
    {
        $page = $this->page('p', ['template_id' => $this->template('[{PART_a}]')->id, 'status' => 'published']);
        $this->place($page, $module, 'a');

        return app(PageRenderer::class)->render($page);
    }

    public function test_an_embedded_module_replaces_its_token(): void
    {
        $this->site();
        $inner = $this->text('inner', '<p>INNER</p>');
        $outer = $this->text('outer', "<p>Before</p>[{MODULE_{$inner->id}}]<p>After</p>");

        $out = $this->render($outer);

        $this->assertMatchesRegularExpression('~Before</p>\s*<section class="cms-module cms-richtext" id="module-'.$inner->id.'">\s*<p>INNER</p>~', $out['body']);
        $this->assertStringNotContainsString('[{MODULE_', $out['body']);
        $this->assertSame([], $out['errors']);
    }

    public function test_a_loop_is_cut_and_reported_and_the_page_still_renders(): void
    {
        $this->site();
        $a = $this->text('a');
        $b = $this->text('b', "B[{MODULE_{$a->id}}]");
        $this->setText($a, "A[{MODULE_{$b->id}}][{MODULE_{$a->id}}]");

        $out = $this->render($a);

        $this->assertStringContainsString('A', $out['body']);
        $this->assertStringContainsString('B', $out['body']);
        $this->assertSame(['loop', 'loop'], array_column($out['errors'], 'error'));
        $this->assertSame(1, substr_count($out['body'], "id=\"module-{$b->id}\""));
    }

    public function test_nesting_deeper_than_three_levels_is_cut(): void
    {
        $this->site();
        $m = [];
        for ($i = 0; $i < 5; $i++) {
            $m[$i] = $this->text("m{$i}");
        }
        for ($i = 0; $i < 4; $i++) {
            $this->setText($m[$i], "L{$i}[{MODULE_{$m[$i + 1]->id}}]");
        }

        $out = $this->render($m[0]);

        $this->assertStringContainsString('L2', $out['body']);
        $this->assertStringNotContainsString('L3', $out['body']);
        $this->assertSame('too deep', $out['errors'][0]['error']);
    }

    public function test_missing_and_disabled_modules_print_nothing_and_are_reported(): void
    {
        $this->site();
        $off = $this->text('off', '<p>HIDDEN</p>');
        $off->update(['is_enabled' => false]);
        $outer = $this->text('outer', "x[{MODULE_{$off->id}}]y[{MODULE_999999}]z");

        $out = $this->render($outer);

        $this->assertStringContainsString('xyz', $out['body']);
        $this->assertStringNotContainsString('HIDDEN', $out['body']);
        $this->assertSame(['missing or disabled', 'missing or disabled'], array_column($out['errors'], 'error'));
    }

    public function test_the_page_content_can_embed_a_module_too(): void
    {
        $this->site();
        $inner = $this->text('inner', '<p>INNER</p>');
        $page = $this->page('p', ['template_id' => $this->template('[{PART_a}]')->id, 'status' => 'published', 'content' => "[{MODULE_{$inner->id}}]"]);
        $view = \App\Models\ModuleView::create(['title' => 'V', 'name' => 'v', 'html' => '<div>{{{page.content}}}</div>']);
        $this->place($page, Module::create(['type_key' => 'news', 'title' => 'host', 'view_id' => $view->id]), 'a');

        $this->assertStringContainsString('<p>INNER</p>', app(PageRenderer::class)->render($page)['body']);
    }
}
