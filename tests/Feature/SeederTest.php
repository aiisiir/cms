<?php

namespace Tests\Feature;

use App\Models\{Locale, ModuleView, Role, Site, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeding_builds_a_usable_installation_and_is_repeatable(): void
    {
        $this->seed();
        $this->seed();

        $this->assertSame(1, Site::count());
        $this->assertEqualsCanonicalizing(['fa', 'en'], Locale::pluck('code')->all());
        $this->assertSame(1, User::count());
        $this->assertTrue(User::first()->isSuperAdmin());
        $this->assertSame(1, Role::where('key', Role::SUPER_ADMIN)->count());
        $this->assertEqualsCanonicalizing(['preset-contact', 'preset-link', 'preset-news', 'preset-richtext', 'preset-content', 'preset-archive', 'preset-print'], ModuleView::where('is_preset', true)->pluck('name')->all());
        $this->assertSame(1, \App\Models\Page::count(), 'one plain home page, not duplicated');
        $this->get('/')->assertRedirect('/fa');
        $this->get('/fa')->assertOk()->assertSee('Hello')->assertSee('Welcome to the AI era.')->assertSee('webnamasaz');
    }
}
