<?php

namespace Tests\Feature;

use App\Models\{Module, Page, Site, Template};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** The opt-in CSP relaxations (inline events per template, script hosts per site) and the shared/new choice when copying a page. */
class ScriptPolicyTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site();
        $this->actingAs($this->user('superadmin'));
    }

    private function csp(string $slug): string
    {
        return $this->get("/fa/{$slug}")->assertOk()->headers->get('Content-Security-Policy');
    }

    private function settings(array $extra): \Illuminate\Testing\TestResponse
    {
        return $this->put('/admin/settings', ['name' => 'Test', 'default_language' => 'fa', 'is_active' => 1] + $extra);
    }

    public function test_a_script_host_needs_the_confirmation_and_then_opens_the_policy_of_public_pages_only(): void
    {
        $this->page('home', ['status' => 'published', 'template_id' => $this->template()->id]);
        $this->assertDoesNotMatchRegularExpression('~script-src[^;]*https://~', $this->csp('home'));

        $this->settings(['script_hosts' => 'cdn.example.com'])->assertSessionHasErrors('script_hosts');
        $this->settings(['script_hosts' => 'https://cdn.example.com/x.js', 'confirm_script_hosts' => 1])->assertSessionHasErrors('script_hosts'); // not a bare host
        $this->settings(['script_hosts' => "CDN.example.com\n*.fonts.example.org", 'confirm_script_hosts' => 1])->assertSessionHasNoErrors();

        $this->assertSame('cdn.example.com *.fonts.example.org', Site::first()->script_hosts);
        $this->assertStringContainsString("script-src 'self' 'nonce-", $this->csp('home'));
        $this->assertMatchesRegularExpression("~script-src 'self' 'nonce-[^']+' https://cdn\.example\.com https://\*\.fonts\.example\.org(;|$)~", $this->csp('home'));

        $this->settings(['script_hosts' => 'cdn.example.com'])->assertSessionHasNoErrors(); // removing one needs no confirmation
        $this->settings(['script_hosts' => ''])->assertSessionHasNoErrors();
        $this->assertNull(Site::first()->script_hosts);
    }

    public function test_inline_events_are_a_per_template_choice_that_needs_the_confirmation(): void
    {
        $t = $this->template('<main>[{PART_a}]</main>', 'one');
        $other = $this->template('<main>[{PART_a}]</main>', 'two');
        $this->page('one', ['status' => 'published', 'template_id' => $t->id]);
        $this->page('two', ['status' => 'published', 'template_id' => $other->id]);
        $form = ['title' => 'one', 'name' => 'one', 'mode' => 'body', 'html' => '<main>[{PART_a}]</main>'];

        $this->put("/admin/templates/{$t->id}", $form + ['inline_events' => 1])->assertSessionHasErrors('inline_events');
        $this->put("/admin/templates/{$t->id}", $form + ['inline_events' => 1, 'confirm_inline_events' => 1])->assertSessionHasNoErrors();

        $this->assertStringContainsString("script-src-attr 'unsafe-inline'", $this->csp('one'));
        $this->assertStringNotContainsString('script-src-attr', $this->csp('two'));

        $this->put("/admin/templates/{$t->id}", $form)->assertSessionHasNoErrors(); // switching it off needs no confirmation
        $this->assertStringNotContainsString('script-src-attr', $this->csp('one'));
    }

    public function test_copying_a_page_asks_shared_or_new_modules_and_the_layout_marks_shared_ones(): void
    {
        $src = $this->page('src', ['template_id' => $this->template()->id]);
        $module = $this->module('Footer');
        $this->place($src, $module, 'hero');

        $this->post("/admin/pages/{$src->id}/copy", ['target_id' => '', 'mode' => 'inside', 'clone_modules' => 0])->assertRedirect();
        $shared = Page::where('slug', 'src-copy')->firstOrFail();
        $this->assertSame([$module->id], $shared->placements()->pluck('module_id')->all());

        $this->post("/admin/pages/{$src->id}/copy", ['target_id' => '', 'mode' => 'inside', 'clone_modules' => 1])->assertRedirect();
        $new = Page::where('slug', 'src-copy-2')->firstOrFail();
        $this->assertNotSame($module->id, $new->placements()->value('module_id'));
        $this->assertSame(2, Module::count());

        $this->get("/admin/pages/{$src->id}/layout")->assertOk()->assertSee('مشترک با 1 صفحه')->assertSee('adm-is-shared', false);
        $this->get("/admin/pages/{$new->id}/layout")->assertOk()->assertDontSee('adm-is-shared', false);
    }
}
