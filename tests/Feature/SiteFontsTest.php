<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Support\SiteFonts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** The site's fonts: upload (real format only), the @font-face rules, removal. */
class SiteFontsTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/fonts-'.bin2hex(random_bytes(4));
        mkdir($this->root);
        $this->app->usePublicPath($this->root);
        $this->site();
        $this->actingAs($this->user('superadmin'));
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->root));
        parent::tearDown();
    }

    private function font(string $name, string $bytes): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    public function test_a_real_font_is_stored_and_listed_and_can_be_removed(): void
    {
        $this->post('/admin/fonts', ['family' => 'Vazirmatn', 'weight' => 700, 'style' => 'normal', 'font' => $this->font('v.woff2', 'wOF2'.str_repeat('x', 40))])->assertSessionHasNoErrors();

        $font = Site::first()->fonts[0];
        $this->assertSame('Vazirmatn', $font['family']);
        $this->assertFileExists($this->root.'/fonts/'.$font['file']);
        $this->get('/admin/fonts')->assertOk()->assertSee('/fonts/'.$font['file']);

        $this->delete('/admin/fonts/'.$font['id'])->assertRedirect();
        $this->assertFileDoesNotExist($this->root.'/fonts/'.$font['file']);
        $this->assertNull(Site::first()->fonts);
    }

    public function test_a_file_that_is_not_a_font_or_has_a_bad_family_name_is_refused(): void
    {
        $this->post('/admin/fonts', ['family' => 'Fake', 'weight' => 400, 'style' => 'normal', 'font' => $this->font('f.woff2', '<?php echo 1;')])->assertSessionHasErrors('font');
        $this->post('/admin/fonts', ['family' => 'x"};body{display:none', 'weight' => 400, 'style' => 'normal', 'font' => $this->font('f.woff2', 'wOF2xxxx')])->assertSessionHasErrors('family');
        $this->post('/admin/fonts', ['family' => 'Ok', 'weight' => 400, 'style' => 'normal', 'font' => $this->font('f.php', 'wOF2xxxx')])->assertSessionHasErrors('font');
        $this->assertNull(Site::first()->fonts);
    }

    public function test_the_font_face_rules_are_built_from_checked_values_only(): void
    {
        $css = SiteFonts::css([
            ['family' => 'Vazirmatn', 'weight' => 400, 'style' => 'normal', 'file' => 'vazirmatn-400-ab12cd34.woff2'],
            ['family' => 'Bad"};x', 'weight' => 400, 'style' => 'normal', 'file' => 'a.woff2'],
            ['family' => 'Evil', 'weight' => 400, 'style' => 'normal', 'file' => '../../x.php'],
            ['family' => 'Other', 'weight' => 400, 'style' => 'normal', 'file' => 'other-400-ab12cd34.woff2'],
        ], ['Vazirmatn', 'Bad"};x', 'Evil']); // «Other» is not chosen, so it is not printed
        $this->assertSame('@font-face{font-family:"Vazirmatn";font-weight:400;font-style:normal;font-display:swap;src:url("/fonts/vazirmatn-400-ab12cd34.woff2") format("woff2")}', $css);
    }

    public function test_only_the_fonts_a_template_or_page_chose_are_printed_and_the_choice_is_validated(): void
    {
        $this->post('/admin/fonts', ['family' => 'Vazirmatn', 'weight' => 400, 'style' => 'normal', 'font' => $this->font('v.woff2', 'wOF2'.str_repeat('x', 40))]);
        $template = $this->template('<main>[{PART_hero}]</main>');
        $page = $this->page('fa-home', ['template_id' => $template->id, 'status' => 'published', 'language' => 'fa']);

        $this->get('/fa/fa-home')->assertOk()->assertDontSee('@font-face', false); // nothing chosen, nothing printed

        $template->update(['fonts' => ['Vazirmatn']]);
        $this->get('/fa/fa-home')->assertOk()->assertSee('font-family:"Vazirmatn"', false);

        $this->put('/admin/pages/'.$page->id, ['name' => 'fa-home', 'language' => 'fa', 'status' => 'published', 'template_id' => $template->id, 'fonts' => ['Nope']])->assertSessionHasErrors('fonts.0');
    }
}
