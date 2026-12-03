<?php

namespace Tests\Feature;

use App\Models\{Locale, Site};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** Panel: site settings (name, default language, languages) and the grouped main menu. */
class SettingsTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    public function test_the_site_and_its_languages_can_be_edited_and_a_language_added(): void
    {
        $this->site();
        $this->actingAs($this->user('superadmin'));
        $fa = Locale::where('code', 'fa')->firstOrFail();

        $this->get('/admin/settings')->assertOk()->assertSee('تنظیمات سایت');
        $response = $this->put('/admin/settings', [
            'name' => 'Expo', 'default_language' => 'fa', 'is_active' => 1,
            'locales' => [$fa->id => ['name' => 'فارسی', 'direction' => 'rtl', 'calendar' => 'jalali']], // not ticked "active", but it is the default: stays on
            'new' => ['code' => 'ar', 'name' => 'العربية', 'direction' => 'rtl', 'calendar' => 'gregorian'],
        ]);
        $response->assertSessionHasNoErrors();
        $this->assertTrue($response->isRedirect(), 'status '.$response->status().' '.($response->exception?->getMessage() ?? substr(strip_tags($response->getContent()), 0, 300)));

        $this->assertSame('Expo', Site::first()->name);
        $this->assertTrue($fa->fresh()->is_active);
        $this->assertTrue(Locale::where('code', 'ar')->exists());
        $this->put('/admin/settings', ['name' => 'Expo', 'default_language' => 'zz'])->assertSessionHasErrors('default_language');
    }

    public function test_the_menu_is_grouped_and_a_template_name_may_be_in_any_language_and_repeat(): void
    {
        $this->site();
        $this->actingAs($this->user('superadmin'));
        $this->get('/admin')->assertOk()->assertSee('مدیریت ساختار')->assertSee('ظاهر نمایشی')->assertSee('مدیریت کاربران')->assertSee('data-collapse', false);

        foreach ([1, 2] as $_) {
            $this->post('/admin/templates', ['title' => 'قالب', 'name' => 'قالب اصلی', 'mode' => 'body', 'html' => '<b>[{PART_a}]</b>'])->assertSessionHasNoErrors();
        }
    }
}
