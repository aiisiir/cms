<?php

namespace Tests\Unit;

use App\Modules\ModuleRegistry;
use InvalidArgumentException;
use Tests\TestCase;

class ModuleRegistryTest extends TestCase
{
    public function test_every_registered_type_has_its_default_view_file(): void
    {
        foreach (ModuleRegistry::all() as $key => $type) {
            $this->assertSame($key, $type->key);
            $this->assertNotSame('', trim($type->defaultViewHtml()), "default view of {$key} is empty");
        }
    }

    public function test_default_views_print_no_comment_text(): void
    {
        // A Mustache comment ends at the first closing double brace; stray text would leak into pages.
        $out = (new \Mustache\Engine)->render(ModuleRegistry::get('records')->defaultViewHtml(), ['module' => ['id' => 1, 'show_title' => false], 'records' => [], 'has_records' => false]);

        $this->assertStringNotContainsString('Mustache basics', $out);
        $this->assertStringNotContainsString('does not', $out);
        $this->assertStringStartsWith('<section', trim($out));
    }

    public function test_unknown_type_fails_loudly(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ModuleRegistry::get('nope');
    }
}
