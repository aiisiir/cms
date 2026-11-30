<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** The editor is a script the browser runs (no JS test here): the panel must offer it on the content forms. */
class EditorAssetsTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    public function test_content_forms_load_the_editor_script_and_mark_the_textarea(): void
    {
        $this->site();
        $this->actingAs($this->user('superadmin'));

        $this->get('/admin/pages/create')->assertSee('/admin/editor.js', false)->assertSee('data-richtext', false);
        $this->assertFileExists(public_path('admin/editor.js'));
    }
}
