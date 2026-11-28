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

    public function test_unknown_type_fails_loudly(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ModuleRegistry::get('nope');
    }
}
