<?php

namespace App\Rendering;

use App\Models\{Locale, Page, Template};
use App\Support\{CspNonce, TemplateHead, TemplateParts};

/**
 * Turns a page into the variables of the Blade shell `site.document`:
 * the template's markup with each [{PART_x}] replaced by its modules' HTML, plus head markup (items + css) and end scripts (items + js).
 *
 * Only enabled modules in parts that EXIST in the template are printed; placements of missing parts
 * stay hidden (see Page::hiddenPlacements()). A view's css/js is added once per page however many
 * modules share the view.
 *
 * Called by: App\Http\Controllers\PageController.  Calls: ModuleRenderer, TemplateParts, CspNonce.
 * Result is consumed by: resources/views/site/document.blade.php.  Head items: App\Support\TemplateHead.
 */
final class PageRenderer
{
    public function __construct(private readonly ModuleRenderer $modules, private readonly CspNonce $nonce) {}

    /**
     * @return array{lang: string, dir: string, title: string, headHtml: string, endHtml: string, document: ?string, body: string, nonce: string, errors: list<array<string, mixed>>}
     */
    public function render(Page $page): array
    {
        // A page without a template gets the raw layout: just its own content in <main>.
        $template = $page->template ?? new Template(['html' => '<main>[{PART_content}]</main>']);
        $locale = Locale::query()->where(['site_id' => $page->site_id, 'code' => $page->language])->first();
        $calendar = $locale?->calendar ?? 'gregorian';

        $parts = [];
        $context = new RenderContext;
        $page->template === null && $parts['content'] = (string) $this->modules->expand($page->content, $page, $calendar, $context);
        foreach ($page->placements()->with('module.view')->get() as $placement) {
            $module = $placement->module;
            if ($module === null || ! $module->is_enabled || ! in_array($placement->part_key, $template->parts, true)) {
                continue;
            }
            $html = $this->modules->render($module, $page, $calendar, $context);
            $html === null || $parts[$placement->part_key] = ($parts[$placement->part_key] ?? '').$html;
        }

        $head = TemplateHead::render($template->head_items, $this->nonce->value);
        // Title: a title item of the template's head wins, then the page's own title, then its name.
        $title = $head['title'] ?? ($page->title ?: $page->name);
        $css = implode("\n", [...$context->css, ...($template->css_enabled ?? true ? [(string) $template->css] : [])]);
        $js = implode("\n", [...$context->js, ...($template->js_enabled ?? true ? [(string) $template->js] : [])]);
        $headHtml = $head['head'].(trim($css) !== '' ? '<style nonce="'.$this->nonce->value.'">'.$css."</style>\n" : '');
        $endHtml = $head['end'].(trim($js) !== '' ? '<script nonce="'.$this->nonce->value.'">'.$js."</script>\n" : '');
        $body = TemplateParts::fill((string) $template->html, $parts);

        return [
            'lang' => $page->language,
            'dir' => $locale?->direction ?? 'ltr',
            'title' => $title,
            'headHtml' => $headHtml,
            'endHtml' => $endHtml,
            // Mode document: the template IS the page; title and head/end items are injected into it.
            'document' => $template->mode === 'document' ? $this->nonce->stamp($this->inject($body, $title, $headHtml, $endHtml)) : null,
            'body' => $this->nonce->stamp($body),
            'nonce' => $this->nonce->value,
            'errors' => $context->errors,
        ];
    }

    /** Puts the title, head markup and end scripts into a complete document (first </head> and last </body>; appended if a tag is missing). */
    private function inject(string $html, string $title, string $headHtml, string $endHtml): string
    {
        $titleTag = '<title>'.e($title).'</title>';
        $replaced = 0;
        $html = (string) preg_replace_callback('~<title\b[^>]*>.*?</title>~is', fn () => $titleTag, $html, 1, $replaced);
        $replaced === 1 || $html = $this->before($html, '</head>', $titleTag."\n", false);

        return $this->before($this->before($html, '</head>', $headHtml, false), '</body>', $endHtml, true);
    }

    private function before(string $html, string $closing, string $insert, bool $last): string
    {
        $pos = $last ? strripos($html, $closing) : stripos($html, $closing);

        return $pos === false ? $html.$insert : substr($html, 0, $pos).$insert.substr($html, $pos);
    }
}
