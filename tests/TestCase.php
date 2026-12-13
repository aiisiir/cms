<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    // Laravel's application is bootstrapped from bootstrap/app.php.

    protected function setUp(): void
    {
        parent::setUp();
        config(['cms.inspect_default' => false]); // most tests look at the type's normal markup; one test turns it on
    }
}
