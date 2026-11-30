<?php

namespace Tests\Unit;

use App\Support\TemplateHead;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TemplateHeadTest extends TestCase
{
    public function test_text_round_trips_and_renders_escaped_with_the_nonce_on_scripts(): void
    {
        $text = "title Expo\nmeta name=viewport content=\"width=device-width, initial-scale=1\"\nlink rel=preload as=font href=/f.woff2 crossorigin\nscript src=https://cdn.test/a.js defer";
        $items = TemplateHead::parse($text);

        $this->assertSame($text, TemplateHead::toText($items));
        $out = TemplateHead::render($items, 'N');
        $this->assertSame('Expo', $out['title']);
        $this->assertStringContainsString('<meta name="viewport" content="width=device-width, initial-scale=1">', $out['head']);
        $this->assertStringContainsString('<link rel="preload" as="font" href="/f.woff2" crossorigin>', $out['head']);
        $this->assertSame('<script src="https://cdn.test/a.js" defer nonce="N"></script>'."\n", $out['end']);
    }

    #[DataProvider('bad')]
    public function test_unsafe_or_incomplete_lines_are_refused(string $line): void
    {
        $this->expectException(InvalidArgumentException::class);
        TemplateHead::parse($line);
    }

    public static function bad(): array
    {
        return [['script src=javascript:alert(1)'], ['script defer'], ['meta content=x'], ['link rel=nope href=/a'], ['style body{}'], ['meta name=a onload=x'], ['link rel=icon href=#x'], ['title']];
    }
}
