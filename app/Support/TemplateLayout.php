<?php

namespace App\Support;

use App\Modules\ModuleRegistry;
use InvalidArgumentException;

/**
 * The page-builder JSON of a template: rows of columns that become the template's HTML.
 *
 *   {"rows": [ {"tag": "section", "attrs": {"class": "x"}, "columns": [
 *       {"width": 8, "tag": "div", "attrs": {...}, "part": "news", "modules": ["news", "links"]} ]} ]}
 *
 * Everything but `columns` (row) is optional: tag defaults to div, attrs to none, width to 12; `part` names the
 * [{PART_name}] the column prints, `modules` lists the module type keys to create in that part.
 * Only the tags in TAGS are accepted (never script or style). Attributes are kept as written; the risky ones
 * (on* handlers, javascript: values...) are listed by risky() so the panel can ask for confirmation.
 *
 * Used by: Admin\TemplateAdminController (parse, html, risky), App\Services\TemplateModules (modules).
 */
final class TemplateLayout
{
    public const TAGS = ['div', 'section', 'main', 'header', 'footer', 'nav', 'article', 'aside', 'ul', 'li'];

    /** The grid the generated rows and columns use; printed with the template's css (Template.layout_css and Site.builder_css). */
    public const CSS = '.cms-row{display:grid;grid-template-columns:repeat(12,minmax(0,1fr));gap:1rem}'
        .'.cms-col-1{grid-column:span 1}.cms-col-2{grid-column:span 2}.cms-col-3{grid-column:span 3}.cms-col-4{grid-column:span 4}.cms-col-5{grid-column:span 5}.cms-col-6{grid-column:span 6}'
        .'.cms-col-7{grid-column:span 7}.cms-col-8{grid-column:span 8}.cms-col-9{grid-column:span 9}.cms-col-10{grid-column:span 10}.cms-col-11{grid-column:span 11}.cms-col-12{grid-column:span 12}'
        .'@media (max-width:48rem){.cms-row>[class*="cms-col-"]{grid-column:1/-1}}';

    /** What every new page's own template starts with: header, the page content (part «content» prints the page's own text), footer. */
    public const STARTER = '{"rows":[{"tag":"header","columns":[{"part":"header"}]},{"tag":"main","columns":[{"part":"content"}]},{"tag":"footer","columns":[{"part":"footer"}]}]}';

    public const STARTER_CSS = ':root{--cms-gap:1rem;--cms-soft:#f4f4f5}body{margin:0;font-family:system-ui,sans-serif;line-height:1.7}'
        .'header,footer{padding:var(--cms-gap);background:var(--cms-soft)}main{padding:var(--cms-gap);min-height:60vh}';

    /** The starter as readable JSON: the value the template form starts with. */
    public static function starterJson(): string
    {
        return json_encode(json_decode(self::STARTER, true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private const ROW_KEYS = ['tag', 'attrs', 'columns'];

    private const COLUMN_KEYS = ['width', 'tag', 'attrs', 'part', 'modules'];

    /** @return array{rows: list<array>} the layout with every default filled in
     *
     * @throws InvalidArgumentException with a Persian message that names the row/column
     */
    public static function parse(string $json): array
    {
        $data = json_decode($json, true);
        if (! is_array($data) || array_keys($data) !== ['rows'] || ! is_array($data['rows']) || $data['rows'] === [] || count($data['rows']) > 50) {
            throw new InvalidArgumentException('ساختار باید JSON معتبر به شکل {"rows": [...]} با ۱ تا ۵۰ ردیف باشد.');
        }
        $parts = [];
        $rows = [];
        foreach (array_values($data['rows']) as $i => $row) {
            $at = 'ردیف '.($i + 1);
            self::keys($row, self::ROW_KEYS, $at);
            if (! isset($row['columns']) || ! is_array($row['columns']) || $row['columns'] === [] || count($row['columns']) > 12) {
                throw new InvalidArgumentException("$at: «columns» باید آرایه‌ای با ۱ تا ۱۲ ستون باشد.");
            }
            $columns = [];
            foreach (array_values($row['columns']) as $j => $col) {
                $where = "{$at}، ستون ".($j + 1);
                self::keys($col, self::COLUMN_KEYS, $where);
                $width = $col['width'] ?? 12;
                if (! is_int($width) || $width < 1 || $width > 12) {
                    throw new InvalidArgumentException("$where: «width» باید عددی صحیح بین ۱ و ۱۲ باشد.");
                }
                $part = $col['part'] ?? null;
                if ($part !== null && (! is_string($part) || ! preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $part))) {
                    throw new InvalidArgumentException("$where: «part» فقط حروف انگلیسی، رقم و _ دارد و با حرف شروع می‌شود.");
                }
                if ($part !== null && in_array($part, $parts, true)) {
                    throw new InvalidArgumentException("$where: نام بخش «{$part}» تکراری است.");
                }
                $part !== null && $parts[] = $part;
                $modules = $col['modules'] ?? [];
                if (! is_array($modules) || count($modules) > 30 || array_filter($modules, fn ($m) => ! is_string($m))) {
                    throw new InvalidArgumentException("$where: «modules» آرایه‌ای از نام نوع ماژول‌ها (حداکثر ۳۰) است.");
                }
                foreach ($modules as $type) {
                    in_array($type, array_keys(ModuleRegistry::all()), true) || throw new InvalidArgumentException("$where: نوع ماژول «{$type}» وجود ندارد.");
                }
                if ($modules !== [] && $part === null) {
                    throw new InvalidArgumentException("$where: برای ماژول‌ها باید «part» هم بنویسید.");
                }
                $columns[] = ['width' => $width, 'tag' => self::tag($col, $where), 'attrs' => self::attrs($col, $where), 'part' => $part, 'modules' => array_values($modules)];
            }
            $rows[] = ['tag' => self::tag($row, $at), 'attrs' => self::attrs($row, $at), 'columns' => $columns];
        }

        return ['rows' => $rows];
    }

    /** The template markup: each row an element holding its column elements; a column prints its part. */
    public static function html(array $layout): string
    {
        $out = [];
        foreach ($layout['rows'] as $row) {
            $columns = array_map(fn (array $c) => self::open($c['tag'], 'cms-col cms-col-'.$c['width'], $c['attrs']).($c['part'] ? '[{PART_'.$c['part'].'}]' : '').'</'.$c['tag'].'>', $row['columns']);
            $out[] = self::open($row['tag'], 'cms-row', $row['attrs'])."\n  ".implode("\n  ", $columns)."\n</{$row['tag']}>";
        }

        return implode("\n", $out);
    }

    /** @return array<string, list<string>> part => module type keys, only the parts that list modules */
    public static function modules(array $layout): array
    {
        $map = [];
        foreach ($layout['rows'] ?? [] as $row) {
            foreach ($row['columns'] as $c) {
                $c['modules'] !== [] && $map[$c['part']] = $c['modules'];
            }
        }

        return $map;
    }

    /** @return list<string> the places that hold an attribute which can run script (event handlers, javascript: values, srcdoc) */
    public static function risky(array $layout): array
    {
        $found = [];
        foreach ($layout['rows'] as $i => $row) {
            foreach ([['ردیف '.($i + 1), $row['attrs']], ...array_map(fn ($c, $j) => ['ردیف '.($i + 1).'، ستون '.($j + 1), $c['attrs']], $row['columns'], array_keys($row['columns']))] as [$at, $attrs]) {
                foreach ($attrs as $name => $value) {
                    if (str_starts_with($name, 'on') || $name === 'srcdoc' || preg_match('/^\s*(javascript|vbscript|data):/i', $value)) {
                        $found[] = "$at: $name";
                    }
                }
            }
        }

        return $found;
    }

    private static function keys(mixed $item, array $allowed, string $at): void
    {
        if (! is_array($item) || array_is_list($item) && $item !== []) {
            throw new InvalidArgumentException("$at: باید یک شیء JSON باشد.");
        }
        if ($unknown = array_diff(array_keys($item), $allowed)) {
            throw new InvalidArgumentException("$at: کلید ناشناخته «".implode('، ', $unknown).'». مجاز: '.implode('، ', $allowed).'.');
        }
    }

    private static function tag(array $item, string $at): string
    {
        $tag = $item['tag'] ?? 'div';
        in_array($tag, self::TAGS, true) || throw new InvalidArgumentException("$at: تگ «".(is_string($tag) ? $tag : '?').'» مجاز نیست. مجاز: '.implode('، ', self::TAGS).'.');

        return $tag;
    }

    /** @return array<string, string> names lower-cased, values as strings */
    private static function attrs(array $item, string $at): array
    {
        $attrs = $item['attrs'] ?? [];
        if (! is_array($attrs) || ($attrs !== [] && array_is_list($attrs))) {
            throw new InvalidArgumentException("$at: «attrs» باید شیء نام و مقدار باشد.");
        }
        $clean = [];
        foreach ($attrs as $name => $value) {
            if (! preg_match('/^[A-Za-z_:][-A-Za-z0-9_:.]*$/', (string) $name) || ! (is_string($value) || is_int($value) || is_float($value))) {
                throw new InvalidArgumentException("$at: ویژگی «{$name}» نامعتبر است (نام انگلیسی و مقدار متن یا عدد).");
            }
            $clean[strtolower($name)] = (string) $value;
        }

        return $clean;
    }

    private static function open(string $tag, string $class, array $attrs): string
    {
        $class = trim($class.' '.($attrs['class'] ?? ''));
        unset($attrs['class']);
        $html = '<'.$tag.' class="'.e($class).'"';
        foreach ($attrs as $name => $value) {
            $html .= ' '.$name.'="'.e($value).'"';
        }

        return $html.'>';
    }
}
