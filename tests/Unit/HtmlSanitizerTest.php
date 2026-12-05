<?php

namespace Tests\Unit;

use App\Support\HtmlSanitizer;
use Tests\TestCase;

class HtmlSanitizerTest extends TestCase
{
    public function test_scripts_handlers_iframes_and_bad_urls_are_removed(): void
    {
        $clean = HtmlSanitizer::clean('<p onclick="x()">سلام</p><script>alert(1)</script><iframe src="https://evil.test"></iframe>'
            .'<a href="javascript:alert(1)">bad</a><img src="https://evil.test/p.png" onerror="x()"><svg onload="x()"></svg>');

        $this->assertStringContainsString('سلام', $clean);
        foreach (['script', 'onclick', 'iframe', 'javascript:', 'evil.test', 'onerror', '<svg'] as $needle) {
            $this->assertStringNotContainsString($needle, $clean);
        }
    }

    public function test_safe_formatting_links_and_local_images_survive(): void
    {
        $clean = HtmlSanitizer::clean('<h2>تیتر</h2><p><strong>پررنگ</strong> <a href="https://example.com" target="_blank">لینک</a></p><img src="/uploads/a.jpg" alt="عکس">');

        $this->assertStringContainsString('<h2>تیتر</h2>', $clean);
        $this->assertStringContainsString('<strong>پررنگ</strong>', $clean);
        $this->assertStringContainsString('rel="noreferrer noopener"', $clean);
        $this->assertStringContainsString('src="/uploads/a.jpg"', $clean);
    }

    public function test_text_align_style_becomes_a_class_because_csp_blocks_inline_styles(): void
    {
        $clean = HtmlSanitizer::clean('<p style="text-align: center; color: red">x</p>');

        $this->assertStringContainsString('class="ta-center"', $clean);
        $this->assertStringNotContainsString('style=', $clean);
        $this->assertStringNotContainsString('red', $clean);
    }

    public function test_empty_input_stays_null(): void
    {
        $this->assertNull(HtmlSanitizer::clean('  '));
        $this->assertNull(HtmlSanitizer::clean(null));
    }

    public function test_same_site_video_audio_and_download_links_survive_but_external_sources_do_not(): void
    {
        $clean = HtmlSanitizer::clean('<video src="/media/5/a.mp4" controls width="320" onplay="x()"></video><audio src="/media/6/b.mp3" controls></audio>'
            .'<a href="/media/7/c.pdf" download>دانلود</a><video src="https://evil.test/v.mp4" controls></video>');

        $this->assertStringContainsString('<video src="/media/5/a.mp4" controls="controls" width="320"></video>', $clean); // a real closing tag: <video/> would swallow what follows in HTML5
        $this->assertStringContainsString('<audio src="/media/6/b.mp3" controls="controls"></audio>', $clean);
        $this->assertStringContainsString('href="/media/7/c.pdf" download="', $clean);
        $this->assertStringNotContainsString('onplay', $clean);
        $this->assertStringNotContainsString('evil.test', $clean);
    }

    public function test_palette_colours_sizes_and_fonts_become_classes_and_everything_else_is_dropped(): void
    {
        $clean = HtmlSanitizer::clean('<p style="color: #DC2626; font-size: 24px; font-family: serif">a</p>'
            .'<table><tr><td style="background-color: rgb(22, 163, 74)">b</td><td style="color: #123456; font-size: 99px; position: fixed">c</td></tr></table>');

        $this->assertStringContainsString('class="c-dc2626 fs-24 ff-serif"', $clean);
        $this->assertStringContainsString('class="bg-16a34a"', $clean);
        $this->assertStringNotContainsString('style=', $clean);
        $this->assertStringNotContainsString('123456', $clean);
        $this->assertStringNotContainsString('position', $clean);
    }

    public function test_the_palette_is_the_same_in_config_stylesheet_and_editor(): void
    {
        foreach (config('cms.editor_colors') as $hex) {
            $this->assertStringContainsString(".c-{$hex}{", file_get_contents(public_path('content.css')));
            $this->assertStringContainsString(".bg-{$hex}{", file_get_contents(public_path('content.css')));
            $this->assertStringContainsString("'{$hex}'", file_get_contents(public_path('admin/editor.js')));
        }
    }
}
