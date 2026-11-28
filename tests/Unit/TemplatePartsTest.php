<?php

namespace Tests\Unit;

use App\Support\TemplateParts;
use PHPUnit\Framework\TestCase;

class TemplatePartsTest extends TestCase
{
    public function test_extracts_distinct_part_names_in_order(): void
    {
        $html = '<header>[{PART_top}]</header><main>[{PART_body_1}]</main>[{PART_top}]';

        $this->assertSame(['top', 'body_1'], TemplateParts::extract($html));
    }

    public function test_only_english_names_that_start_with_a_letter_count(): void
    {
        $this->assertSame([], TemplateParts::extract('[{PART_بالا}] [{PART_1abc}] [{PART_}] [PART_x] {PART_y} [{part_z}]'));
    }

    public function test_fill_replaces_every_placeholder_and_empties_unknown_ones(): void
    {
        $html = '<a>[{PART_a}]</a><b>[{PART_b}]</b><i>[{PART_a}]</i>';

        $this->assertSame('<a>X</a><b></b><i>X</i>', TemplateParts::fill($html, ['a' => 'X']));
    }

    public function test_replacement_text_is_inserted_literally(): void
    {
        $this->assertSame('$1 \\1 ${a}', TemplateParts::fill('[{PART_a}]', ['a' => '$1 \\1 ${a}']));
    }
}
