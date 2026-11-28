<?php

namespace App\Rendering;

use App\Models\{Locale, Page};
use App\Support\{CspNonce, TemplateParts};

/**
 * Turns a page into the variables of the Blade shell `site.document`:
 * the template's markup with each [{PART_x}] replaced by its modules' HTML, plus the css/js/links.
 *
 * Only enabled modules in parts that EXIST in the template are printed; placements of missing parts
 * stay hidden (see Page::hiddenPlacements()). A view's css/js is added once per page however many
 * modules share the view.
 *
 * Called by: App\Http\Controllers\PageController.  Calls: ModuleRenderer, TemplateParts, CspNonce.
 * Result is consumed by: resources/views/site/document.blade.php.
 */
final class PageRenderer
{
    public function __construct(private readonly ModuleRenderer $modules, private readonly CspNonce $nonce) {}

    /**
     * @return array{lang: string, dir: string, title: string, head: string, links: list<array{type: string, url: string, defer: bool}>, css: string, js: string, body: string, nonce: string}
     */
    public function render(Page $page): array
    {
        $template = $page->template;
        $locale = Locale::query()->where(['site_id' => $page->site_id, 'code' => $page->language])->first();
        $calendar = $locale?->calendar ?? 'gregorian';

        $parts = [];
        $css = [];
        $js = [];
        foreach ($page->placements()->with('module.view')->get() as $placement) {
            $module = $placement->module;
            if (! $module->is_enabled || ! in_array($placement->part_key, $template->parts, true)) {
                continue;
            }
            $rendered = $this->modules->render($module, $page, $calendar);
            if ($rendered === null) {
                continue;
            }
            $parts[$placement->part_key] = ($parts[$placement->part_key] ?? '').$rendered->html;
            $rendered->css && $css[$rendered->viewKey] = $rendered->css;
            $rendered->js && $js[$rendered->viewKey] = $rendered->js;
        }

        return [
            'lang' => $page->language,
            'dir' => $locale?->direction ?? 'ltr',
            'title' => $page->title,
            'head' => $this->nonce->stamp((string) $template->head),
            'links' => $this->links($template->external_links ?? []),
            'css' => implode("\n", [...$css, (string) $template->css]),
            'js' => implode("\n", [...$js, (string) $template->js]),
            'body' => $this->nonce->stamp(TemplateParts::fill((string) $template->html, $parts)),
            'nonce' => $this->nonce->value,
        ];
    }

    /**
     * External stylesheets/scripts declared on the template. Only http(s) and site-relative URLs pass,
     * so a typo (or a javascript: URL) cannot become a script source.
     *
     * @param  list<array<string, mixed>>  $links
     * @return list<array{type: string, url: string, defer: bool}>
     */
    private function links(array $links): array
    {
        $out = [];
        foreach ($links as $link) {
            $type = $link['type'] ?? '';
            $url = ModuleData::safeUrl($link['href'] ?? $link['src'] ?? null);
            if (in_array($type, ['style', 'script'], true) && $url !== null && ! str_starts_with($url, '#') && ! str_starts_with($url, 'mailto:') && ! str_starts_with($url, 'tel:')) {
                $out[] = ['type' => $type, 'url' => $url, 'defer' => (bool) ($link['defer'] ?? false)];
            }
        }

        return $out;
    }
}
