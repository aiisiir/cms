<?php

namespace Tests\Unit;

use App\Support\TemplateHead;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TemplateHeadTest extends TestCase
{
    public function test_rows_round_trip_and_render_escaped_with_the_nonce(): void
    {
        $rows = [
            ['tag' => 'title', 'attrs' => '', 'text' => 'Expo', 'enabled' => true],
            ['tag' => 'meta', 'attrs' => 'name=viewport content="width=device-width, initial-scale=1"', 'text' => '', 'enabled' => true],
            ['tag' => 'link', 'attrs' => 'rel=preload as=font href=/f.woff2 crossorigin', 'text' => '', 'enabled' => true],
            ['tag' => 'script', 'attrs' => 'src=https://cdn.test/a.js defer', 'text' => '', 'enabled' => true],
            ['tag' => 'script', 'attrs' => '', 'text' => 'var a=1', 'enabled' => true],
            ['tag' => 'style', 'attrs' => '', 'text' => 'p{}', 'enabled' => true],
        ];
        $items = TemplateHead::fromRows($rows);

        $this->assertSame($rows, TemplateHead::toRows($items));
        $out = TemplateHead::render($items, 'N');
        $this->assertSame('Expo', $out['title']);
        $this->assertStringContainsString('<meta name="viewport" content="width=device-width, initial-scale=1">', $out['head']);
        $this->assertStringContainsString('<link rel="preload" as="font" href="/f.woff2" crossorigin>', $out['head']);
        $this->assertStringContainsString('<style nonce="N">p{}</style>', $out['head']);
        $this->assertStringContainsString('<script src="https://cdn.test/a.js" defer nonce="N"></script>', $out['end']);
        $this->assertStringContainsString('<script nonce="N">var a=1</script>', $out['end']);
    }

    #[DataProvider('bad')]
    public function test_unsafe_or_incomplete_rows_are_refused(array $row, bool $pageLevel = false): void
    {
        $this->expectException(InvalidArgumentException::class);
        TemplateHead::fromRows([$row], $pageLevel);
    }

    public static function bad(): array
    {
        return [
            [['tag' => 'script', 'attrs' => 'src=javascript:alert(1)']],
            [['tag' => 'script', 'attrs' => 'defer']],
            [['tag' => 'meta', 'attrs' => 'content=x']],
            [['tag' => 'link', 'attrs' => 'rel=nope href=/a']],
            [['tag' => 'meta', 'attrs' => 'name=a onload=x']],
            [['tag' => 'link', 'attrs' => 'rel=icon href=#x']],
            [['tag' => 'title', 'attrs' => 'x']],
            [['tag' => 'style', 'text' => 'a{}</style><script>x</script>']],
            [['tag' => 'jsonld', 'text' => 'not json']],
            [['tag' => 'body', 'attrs' => 'x=y']],
            [['tag' => 'script', 'attrs' => 'src=/a.js'], true],
            [['tag' => 'style', 'text' => 'p{}'], true],
            [['tag' => 'link', 'attrs' => 'rel=stylesheet href=/a.css'], true],
        ];
    }

    public function test_merge_replaces_by_identity_and_appends_the_rest(): void
    {
        $merged = TemplateHead::merge(
            [['tag' => 'title', 'text' => 'T'], ['tag' => 'meta', 'attrs' => ['name' => 'robots', 'content' => 'no']], ['tag' => 'style', 'text' => 's']],
            [['tag' => 'title', 'text' => 'P'], ['tag' => 'meta', 'attrs' => ['name' => 'robots', 'content' => 'yes']], ['tag' => 'meta', 'attrs' => ['name' => 'x', 'content' => '1']]],
        );

        $this->assertSame(['s', 'P', 'yes', '1'], [$merged[0]['text'], $merged[1]['text'], $merged[2]['attrs']['content'], $merged[3]['attrs']['content']]);
    }
}
