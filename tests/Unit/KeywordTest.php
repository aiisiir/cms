<?php

namespace Tests\Unit;

use App\Auth\Permission;
use App\Models\Keyword;
use PHPUnit\Framework\TestCase;

class KeywordTest extends TestCase
{
    public function test_normalize_folds_arabic_letters_zwnj_diacritics_and_case(): void
    {
        $this->assertSame('کتاب خانه', Keyword::normalize("  كتاب\u{200C}خانه "));
        $this->assertSame('door', Keyword::normalize('DOOR'));
    }

    public function test_code_writing_permissions_are_not_assignable(): void
    {
        $this->assertNotContains('templates.manage', Permission::assignable());
        $this->assertContains('pages.manage', Permission::assignable());
    }
}
