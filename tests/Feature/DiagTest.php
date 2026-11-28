<?php

namespace Tests\Feature;

use App\Models\ErrorLog;
use App\Support\Diag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** Reference codes for server errors and the log behind them. */
class DiagTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    public function test_an_error_gets_a_code_and_a_row_without_the_query_string(): void
    {
        $this->site();
        $this->get('/fa/x?token=secret');
        $code = Diag::report(new \RuntimeException('boom'), ['module_id' => 7]);

        $row = ErrorLog::where('code', $code)->firstOrFail();
        $this->assertMatchesRegularExpression('~^E-[A-HJKMNP-Z2-9]{8}$~', $code);
        $this->assertSame(['RuntimeException', 'boom', 7], [$row->class, $row->message, $row->context['module_id']]);
        $this->assertStringNotContainsString('secret', json_encode($row->toArray()));
    }

    public function test_a_broken_view_is_logged_with_its_ids_and_the_page_still_renders(): void
    {
        $this->site();
        $view = \App\Models\ModuleView::create(['title' => 'Bad', 'name' => 'bad', 'html' => '{{#records}}unclosed']);
        $module = $this->module(attrs: ['view_id' => $view->id]);
        $page = $this->page('home', ['template_id' => $this->template()->id, 'status' => 'published', 'is_home' => true]);
        $this->place($page, $module, 'hero');

        $this->get('/fa')->assertOk();

        $row = ErrorLog::firstOrFail();
        $this->assertSame([$module->id, $page->id], [$row->context['module_id'], $row->context['page_id']]);
    }

    public function test_only_the_super_admin_holds_the_diagnostics_permission(): void
    {
        $this->assertNotContains('diagnostics.view', \App\Auth\Permission::assignable());
    }
}
