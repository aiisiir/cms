<?php

namespace App\Support;

use App\Rendering\ModuleData;
use InvalidArgumentException;

/**
 * Head items of a template («آیتم‌های سربرگ»): a short, checked list instead of raw head markup.
 *
 * Panel text, one item per line:   tag attr=value attr="value with spaces" flag
 *     title Iran Building Expo
 *     meta name=viewport content="width=device-width, initial-scale=1"
 *     link rel=preload as=font href=/fonts/a.woff2 crossorigin
 *     script src=https://cdn.example/a.js defer
 * Only tags/attributes in ALLOWED exist; href/src must be http(s) or site-relative. Everything is escaped on output,
 * scripts get the CSP nonce. Parsed by TemplateAdminController (panel text -> JSON), printed by PageRenderer.
 */
final class TemplateHead
{
    /** tag => allowed attributes */
    private const ALLOWED = [
        'meta' => ['name', 'property', 'content', 'charset'],
        'link' => ['rel', 'href', 'as', 'type', 'crossorigin', 'media', 'sizes', 'integrity', 'hreflang'],
        'script' => ['src', 'defer', 'async', 'type', 'integrity', 'crossorigin'],
    ];

    private const LINK_RELS = ['stylesheet', 'preload', 'prefetch', 'preconnect', 'dns-prefetch', 'icon', 'apple-touch-icon', 'manifest', 'alternate'];

    /** attributes that may be written without a value */
    private const FLAGS = ['defer', 'async', 'crossorigin'];

    /**
     * @return list<array<string, mixed>>
     *
     * @throws InvalidArgumentException naming the bad line
     */
    public static function parse(string $text): array
    {
        $items = [];
        foreach (preg_split('/\R/', trim($text)) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            [$tag, $rest] = array_pad(preg_split('/\s+/', $line, 2), 2, '');
            $tag = strtolower($tag);
            if ($tag === 'title') {
                $rest !== '' || throw new InvalidArgumentException("خط «{$line}»: عنوان خالی است.");
                $items[] = ['tag' => 'title', 'text' => $rest];

                continue;
            }
            isset(self::ALLOWED[$tag]) || throw new InvalidArgumentException("خط «{$line}»: فقط title، meta، link و script مجازند.");
            $items[] = ['tag' => $tag, 'attrs' => self::attributes($tag, $rest, $line)];
        }

        return $items;
    }

    /** The panel text for stored items (inverse of parse). */
    public static function toText(?array $items): string
    {
        $lines = [];
        foreach ($items ?? [] as $item) {
            if ($item['tag'] === 'title') {
                $lines[] = 'title '.$item['text'];

                continue;
            }
            $lines[] = $item['tag'].collect($item['attrs'])->map(fn ($v, $k) => $v === true ? " {$k}" : " {$k}=".(preg_match('/^\S+$/', $v) && ! str_contains($v, '"') ? $v : '"'.$v.'"'))->implode('');
        }

        return implode("\n", $lines);
    }

    /**
     * @return array{title: ?string, head: string, end: string} title item text; markup for <head>; <script> tags for before </body>
     */
    public static function render(?array $items, string $nonce): array
    {
        $out = ['title' => null, 'head' => '', 'end' => ''];
        foreach ($items ?? [] as $item) {
            if ($item['tag'] === 'title') {
                $out['title'] = $item['text'];

                continue;
            }
            $attrs = collect($item['attrs'])->map(fn ($v, $k) => $v === true ? $k : $k.'="'.e($v).'"')->implode(' ');
            if ($item['tag'] === 'script') {
                $out['end'] .= '<script '.$attrs.' nonce="'.$nonce.'"></script>'."\n";
            } else {
                $out['head'] .= '<'.$item['tag'].' '.$attrs.'>'."\n";
            }
        }

        return $out;
    }

    /** @return array<string, string|true> */
    private static function attributes(string $tag, string $rest, string $line): array
    {
        preg_match_all('/([a-z][a-z0-9-]*)(?:=(?:"([^"]*)"|(\S+)))?/i', $rest, $m, PREG_SET_ORDER);
        $attrs = [];
        foreach ($m as $a) {
            $name = strtolower($a[1]);
            in_array($name, self::ALLOWED[$tag], true) || throw new InvalidArgumentException("خط «{$line}»: ویژگی {$name} برای {$tag} مجاز نیست.");
            $value = ($a[3] ?? '') !== '' ? $a[3] : ($a[2] ?? null);
            if ($value === null || $value === '') {
                in_array($name, self::FLAGS, true) || throw new InvalidArgumentException("خط «{$line}»: ویژگی {$name} مقدار می‌خواهد.");
                $attrs[$name] = true;

                continue;
            }
            if (in_array($name, ['href', 'src'], true) && (ModuleData::safeUrl($value) === null || preg_match('~^(#|mailto:|tel:)~i', $value))) {
                throw new InvalidArgumentException("خط «{$line}»: نشانی باید http(s) یا نسبی باشد.");
            }
            $attrs[$name] = $value;
        }
        $ok = match ($tag) {
            'meta' => isset($attrs['name']) || isset($attrs['property']) || isset($attrs['charset']),
            'link' => isset($attrs['href'], $attrs['rel']) && in_array($attrs['rel'], self::LINK_RELS, true),
            'script' => isset($attrs['src']) && ($attrs['type'] ?? 'module') === 'module',
        };
        $ok || throw new InvalidArgumentException("خط «{$line}»: ناقص یا نامعتبر است (meta: name/property/charset؛ link: rel مجاز + href؛ script: src و type فقط module).");

        return $attrs;
    }
}
