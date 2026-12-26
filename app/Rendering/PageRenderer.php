<?php

namespace App\Rendering;

use App\Models\{Locale, Page, Site, Template};
use App\Support\{AssetBundle, CspNonce, SiteFonts, TemplateHead, TemplateLayout, TemplateParts};

/**
 * Turns a page into the variables of the Blade shell `site.document`:
 * the template's markup with each [{PART_x}] replaced by its modules' HTML, plus head markup (items + css) and end scripts (items + js).
 *
 * Only enabled modules in parts that EXIST in the template are printed; placements of missing parts
 * stay hidden (see Page::hiddenPlacements()). A view's css/js is added once per page however many
 * modules share the view.
 *
 * Called by: App\Http\Controllers\PageController.  Calls: ModuleRenderer, TemplateParts, CspNonce.
 * Result is consumed by: resources/views/site/document.blade.php.  Head items: App\Support\TemplateHead.  Mode document: the template is the whole page, nothing but the views' css/js is added.
 */
final class PageRenderer
{
    public function __construct(private readonly ModuleRenderer $modules, private readonly CspNonce $nonce) {}

    /**
     * @return array{lang: string, dir: string, title: string, headHtml: string, endHtml: string, document: ?string, body: string, nonce: string, errors: list<array<string, mixed>>}
     */
    public function render(Page $page): array
    {
        // A page without a template gets the raw layout: just its own content in <main>. With a template, the page's own content prints where it has [{PART_content}].
        $template = $page->template ?? new Template(['html' => '<main>[{PART_content}]</main>']);
        $locale = Locale::query()->where(['site_id' => $page->site_id, 'code' => $page->language])->first();
        $calendar = $locale?->calendar ?? 'gregorian';

        $parts = [];
        $context = new RenderContext;
        ($page->template === null || in_array('content', $template->parts ?? [], true)) && $parts['content'] = (string) $this->modules->expand($page->content, $page, $calendar, $context);
        foreach ($page->placements()->with('module.view')->get() as $placement) {
            $module = $placement->module;
            if ($module === null || ! $module->is_enabled || ! in_array($placement->part_key, $template->parts, true)) {
                continue;
            }
            $html = $this->modules->render($module, $page, $calendar, $context, $placement->part_key);
            $html === null || $parts[$placement->part_key] = ($parts[$placement->part_key] ?? '').$html;
        }

        $this->nonce->inlineEvents = (bool) $template->inline_events; // (a page without a template has none)
        $site = Site::query()->find($page->site_id);
        $this->nonce->scriptHosts = $site?->scriptHosts() ?? [];
        $families = array_merge($template->fonts ?? [], $page->fonts ?? []); // only the fonts this template and this page chose
        $site?->fonts && $families && $context->css['fonts'] = SiteFonts::css($site->fonts, $families);

        $body = TemplateParts::fill((string) $template->html, $parts);
        $nonce = $this->nonce->value;
        $viewCss = implode("\n", $context->css);
        $viewJs = implode("\n", $context->js);
        $link = fn (?string $u) => $u ? '<link rel="stylesheet" href="'.$u."\">\n" : '';
        $script = fn (?string $u) => $u ? '<script src="'.$u."\" defer></script>\n" : '';

        if ($template->mode === 'document') {
            // The template is the whole page and its author owns everything in it (title, SEO, Open Graph, css, js).
            // Only what the modules' views need is added, so the modules still look and work right.
            $this->nonce->styleAttributes = true; // static designs are full of style="…" attributes, which a nonce cannot cover
            $document = $this->before($body, '</head>', $link(AssetBundle::url($viewCss, 'css')), false);
            $document = $this->before($document, '</body>', $script(AssetBundle::url($viewJs, 'js')), true);

            return ['lang' => $page->language, 'dir' => $locale?->direction ?? 'ltr', 'title' => $page->title ?: $page->name, 'headHtml' => '', 'endHtml' => '', 'document' => $this->nonce->stamp($document), 'body' => '', 'nonce' => $nonce, 'errors' => $context->errors];
        }

        // Mode body: the CMS builds <head> from the head items (page items override the template's) and the css/js.
        $head = TemplateHead::render(TemplateHead::merge($template->head_items, $page->head_items), $nonce);
        // Title: a title item wins, then the page's own title, then its name.
        $title = $head['title'] ?? ($page->title ?: $page->name);
        $grid = $template->mode === 'json' && $template->layout_css && Site::query()->whereKey($page->site_id)->value('builder_css') ? TemplateLayout::CSS : '';
        $css = implode("\n", array_filter([$viewCss, $grid, ...($template->css_enabled ?? true ? [(string) $template->css] : [])], 'strlen'));
        $js = implode("\n", array_filter([$viewJs, ...($template->js_enabled ?? true ? [(string) $template->js] : [])], 'strlen'));

        return [
            'lang' => $page->language,
            'dir' => $locale?->direction ?? 'ltr',
            'title' => $title,
            'headHtml' => $head['head'].$link(AssetBundle::url($css, 'css')),
            'endHtml' => $head['end'].$script(AssetBundle::url($js, 'js')),
            'document' => null,
            'body' => $this->nonce->stamp($body),
            'nonce' => $nonce,
            'errors' => $context->errors,
        ];
    }

    private function before(string $html, string $closing, string $insert, bool $last): string
    {
        $pos = $last ? strripos($html, $closing) : stripos($html, $closing);

        return $pos === false ? $html.$insert : substr($html, 0, $pos).$insert.substr($html, $pos);
    }
}
