<?php

namespace App\Support;

use App\Rendering\ModuleData;
use InvalidArgumentException;

/**
 * Head items («آیتم‌های سربرگ»): the checked, structured content of a page's <head>, managed one item at a time
 * in the panel at TEMPLATE level (every tag) and PAGE level (the SEO-safe subset). A page item replaces a template
 * item with the same identity (same title / same meta name / same canonical ...); everything else is added.
 *
 * Item shapes (stored as JSON):
 *   {"tag":"title","text":".."}                      {"tag":"meta","attrs":{"name":"robots","content":"index"}}
 *   {"tag":"link","attrs":{"rel":"canonical","href":"/fa/x"}}   {"tag":"script","attrs":{"src":"/a.js","defer":true}}
 *   {"tag":"script","text":"var a=1"} (inline)       {"tag":"style","text":"p{}"}
 *   {"tag":"jsonld","text":"{\"@context\":..}"}      (structured data; must be valid JSON)
 * Panel rows (fromRows/toRows) carry attributes as one line:  name=viewport content="width=device-width, initial-scale=1".
 * Only the tags/attributes below exist; href/src must be http(s) or site-relative; everything is escaped on output and
 * scripts/styles get the CSP nonce. Printed by App\Rendering\PageRenderer.
 */
final class TemplateHead
{
    /** tag => allowed attributes */
    private const ALLOWED = [
        'meta' => ['name', 'property', 'content', 'charset'],
        'link' => ['rel', 'href', 'as', 'type', 'crossorigin', 'media', 'sizes', 'integrity', 'hreflang'],
        'script' => ['src', 'defer', 'async', 'type', 'integrity', 'crossorigin'],
    ];

    private const LINK_RELS = ['stylesheet', 'preload', 'prefetch', 'preconnect', 'dns-prefetch', 'icon', 'apple-touch-icon', 'manifest', 'alternate', 'canonical', 'prev', 'next'];

    /** what a PAGE editor may add: no scripts or stylesheets (those are the super admin's, at template level) */
    private const PAGE_TAGS = ['title', 'meta', 'link', 'jsonld'];

    private const PAGE_RELS = ['canonical', 'alternate', 'prev', 'next', 'icon'];

    /** attributes that may be written without a value */
    private const FLAGS = ['defer', 'async', 'crossorigin'];

    /** @return list<string> every tag a template row may use */
    public static function tags(bool $pageLevel): array
    {
        return $pageLevel ? self::PAGE_TAGS : ['title', 'meta', 'link', 'style', 'script', 'jsonld'];
    }

    /**
     * Panel rows -> stored items. Empty rows are skipped.
     *
     * @param  list<array{tag?: string, attrs?: string, text?: string}>  $rows
     * @return list<array<string, mixed>>
     *
     * @throws InvalidArgumentException naming the row
     */
    public static function fromRows(array $rows, bool $pageLevel = false): array
    {
        $items = [];
        foreach (array_values($rows) as $i => $row) {
            $tag = (string) ($row['tag'] ?? '');
            $attrs = trim((string) ($row['attrs'] ?? ''));
            $text = trim((string) ($row['text'] ?? ''));
            if ($tag === '' || ($attrs === '' && $text === '')) {
                continue;
            }
            $n = $i + 1;
            in_array($tag, self::tags($pageLevel), true) || throw new InvalidArgumentException("ردیف {$n}: این نوع آیتم اینجا مجاز نیست.");
            $items[] = match ($tag) {
                'title' => $text !== '' ? ['tag' => 'title', 'text' => $text] : throw new InvalidArgumentException("ردیف {$n}: عنوان خالی است."),
                'style' => self::code('style', $text, $attrs, $n),
                'jsonld' => self::jsonld($text, $n),
                'script' => $text !== '' ? self::code('script', $text, $attrs, $n) : ['tag' => 'script', 'attrs' => self::attributes('script', $attrs, $n, $pageLevel)],
                default => ['tag' => $tag, 'attrs' => self::attributes($tag, $attrs, $n, $pageLevel)],
            };
        }

        return $items;
    }

    /** Rows an editor sees: everyone sees the SEO-safe items, only the super admin also sees style/script. */
    public static function rowsFor(?array $items, bool $super): array
    {
        return self::toRows($super ? $items : array_values(array_filter($items ?? [], fn ($i) => ! self::isCode($i))));
    }

    /**
     * Rows -> items for a page or record. A non-super editor cannot write style/script, and saving never erases the
     * ones the super admin put there (they are kept as they were).
     *
     * @throws InvalidArgumentException naming the row
     */
    public static function saveFor(array $rows, ?array $existing, bool $super): array
    {
        $items = self::fromRows($rows, pageLevel: ! $super);

        return $super ? $items : [...$items, ...array_values(array_filter($existing ?? [], fn ($i) => self::isCode($i)))];
    }

    private static function isCode(array $item): bool
    {
        return in_array($item['tag'], ['style', 'script'], true);
    }

    /** Stored items -> panel rows (inverse of fromRows). @return list<array{tag: string, attrs: string, text: string}> */
    public static function toRows(?array $items): array
    {
        return array_map(fn ($i) => [
            'tag' => $i['tag'],
            'attrs' => collect($i['attrs'] ?? [])->map(fn ($v, $k) => $v === true ? $k : $k.'='.(preg_match('/^[^\s"]+$/', $v) ? $v : '"'.$v.'"'))->implode(' '),
            'text' => $i['text'] ?? '',
        ], $items ?? []);
    }

    /** Page items over template items: same identity = the page's wins; the rest are added after. */
    public static function merge(?array $template, ?array $page): array
    {
        $page = $page ?? [];
        $taken = collect($page)->map(fn ($i) => self::identity($i))->filter()->all();
        $kept = collect($template ?? [])->reject(fn ($i) => ($id = self::identity($i)) !== null && in_array($id, $taken, true))->all();

        return array_values([...$kept, ...$page]);
    }

    /**
     * @return array{title: ?string, head: string, end: string} title text; markup for <head>; <script> tags for before </body>
     */
    public static function render(?array $items, string $nonce): array
    {
        $out = ['title' => null, 'head' => '', 'end' => ''];
        foreach ($items ?? [] as $item) {
            $tag = $item['tag'];
            $attrs = collect($item['attrs'] ?? [])->map(fn ($v, $k) => $v === true ? $k : $k.'="'.e($v).'"')->implode(' ');
            if ($tag === 'title') {
                $out['title'] = $item['text'];
            } elseif ($tag === 'style') {
                $out['head'] .= '<style nonce="'.$nonce.'">'.$item['text']."</style>\n";
            } elseif ($tag === 'jsonld') {
                $out['head'] .= '<script type="application/ld+json" nonce="'.$nonce.'">'.json_encode(json_decode($item['text']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP)."</script>\n";
            } elseif ($tag === 'script') {
                $out['end'] .= '<script '.($attrs !== '' ? $attrs.' ' : '').'nonce="'.$nonce.'">'.($item['text'] ?? '')."</script>\n";
            } else {
                $out['head'] .= '<'.$tag.' '.$attrs.">\n";
            }
        }

        return $out;
    }

    private static function identity(array $item): ?string
    {
        $a = $item['attrs'] ?? [];

        return match ($item['tag']) {
            'title' => 'title',
            'meta' => 'meta:'.($a['name'] ?? $a['property'] ?? 'charset'),
            'link' => in_array($a['rel'] ?? '', ['canonical', 'prev', 'next', 'icon', 'manifest'], true) ? 'link:'.$a['rel'] : 'link:'.($a['rel'] ?? '').':'.($a['hreflang'] ?? '').':'.($a['href'] ?? ''),
            default => null,
        };
    }

    /** Inline <style>/<script>: the text must not be able to close its own tag. */
    private static function code(string $tag, string $text, string $attrs, int $n): array
    {
        $attrs === '' || throw new InvalidArgumentException("ردیف {$n}: کد درون‌خطی ویژگی نمی‌گیرد.");
        stripos($text, '</'.$tag) === false || throw new InvalidArgumentException("ردیف {$n}: متن نباید </{$tag} داشته باشد.");

        return ['tag' => $tag, 'text' => $text];
    }

    private static function jsonld(string $text, int $n): array
    {
        $text !== '' && is_array(json_decode($text, true)) || throw new InvalidArgumentException("ردیف {$n}: JSON-LD معتبر نیست.");

        return ['tag' => 'jsonld', 'text' => $text];
    }

    /** @return array<string, string|true> */
    private static function attributes(string $tag, string $rest, int $n, bool $pageLevel): array
    {
        preg_match_all('/([a-z][a-z0-9-]*)(?:=(?:"([^"]*)"|(\S+)))?/i', $rest, $m, PREG_SET_ORDER);
        $attrs = [];
        foreach ($m as $a) {
            $name = strtolower($a[1]);
            in_array($name, self::ALLOWED[$tag], true) || throw new InvalidArgumentException("ردیف {$n}: ویژگی {$name} برای {$tag} مجاز نیست.");
            $value = ($a[3] ?? '') !== '' ? $a[3] : ($a[2] ?? null);
            if ($value === null || $value === '') {
                in_array($name, self::FLAGS, true) || throw new InvalidArgumentException("ردیف {$n}: ویژگی {$name} مقدار می‌خواهد.");
                $attrs[$name] = true;

                continue;
            }
            if (in_array($name, ['href', 'src'], true) && (ModuleData::safeUrl($value) === null || preg_match('~^(#|mailto:|tel:)~i', $value))) {
                throw new InvalidArgumentException("ردیف {$n}: نشانی باید http(s) یا نسبی باشد.");
            }
            $attrs[$name] = $value;
        }
        $ok = match ($tag) {
            'meta' => isset($attrs['name']) || isset($attrs['property']) || isset($attrs['charset']),
            'link' => isset($attrs['href'], $attrs['rel']) && in_array($attrs['rel'], $pageLevel ? self::PAGE_RELS : self::LINK_RELS, true),
            'script' => isset($attrs['src']) && ($attrs['type'] ?? 'module') === 'module',
        };
        $ok || throw new InvalidArgumentException("ردیف {$n}: ناقص یا نامعتبر است (meta: name/property/charset؛ link: rel مجاز + href؛ script: src).");

        return $attrs;
    }
}
