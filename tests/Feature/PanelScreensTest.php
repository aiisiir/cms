<?php

namespace Tests\Feature;

use App\Models\{Category, ErrorLog, Module, ModuleView, Page, Record, Role, Template, User};
use App\Support\Diag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** Every panel screen opens (a Blade/PHP crash on any of them fails here), and the error log's time, range filter and pager work. */
class PanelScreensTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    public function test_every_admin_screen_opens_without_a_server_error(): void
    {
        $this->seed();
        $this->module('M');
        $this->template();
        Category::create(['title' => 'C', 'name' => 'c', 'language' => 'fa']);
        Diag::report(new \RuntimeException('boom'));
        $this->actingAs($this->user('superadmin'));
        $models = ['page' => Page::class, 'module' => Module::class, 'view' => ModuleView::class, 'template' => Template::class, 'category' => Category::class,
            'record' => Record::class, 'user' => User::class, 'role' => Role::class, 'error' => ErrorLog::class];

        $opened = 0;
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! str_starts_with($route->uri(), 'admin') || $route->uri() === 'admin/logout') {
                continue;
            }
            $uri = $route->uri();
            foreach ($route->parameterNames() as $name) {
                $value = $name === 'type' ? 'news' : (isset($models[$name]) ? $models[$name]::query()->value('id') : null);
                if ($value === null) {
                    continue 2; // a screen that needs something this test does not make
                }
                $uri = preg_replace('/\{'.$name.'\??\}/', (string) $value, $uri);
            }
            $this->assertLessThan(500, $this->get('/'.$uri)->status(), "GET /{$uri} crashed");
            $opened++;
        }
        $this->assertGreaterThan(20, $opened);
    }

    public function test_the_error_log_shows_display_time_filters_by_day_and_pages_with_the_panel_pager(): void
    {
        $this->site();
        $this->actingAs($this->user('superadmin'));
        $old = ErrorLog::create(['code' => 'E-OLDOLD22', 'class' => 'X', 'message' => 'old', 'created_at' => '2026-12-01 21:00:00']); // 2026-12-02 00:30 in Tehran
        for ($i = 0; $i < 31; $i++) {
            Diag::report(new \RuntimeException("e{$i}"));
        }

        $this->get('/admin/errors?from=2026-12-02&to=2026-12-02')->assertOk()->assertSee('E-OLDOLD22')->assertSee('2026-12-02 00:30')->assertDontSee('RuntimeException');
        $this->get('/admin/errors?from=2026-12-03')->assertDontSee('E-OLDOLD22');
        $this->get('/admin/errors')->assertOk()->assertSee('adm-pager', false);
        $this->assertEqualsWithDelta(now()->timestamp, ErrorLog::latest('id')->first()->created_at->timestamp, 5);
        $this->assertNotNull($old);
    }
}
