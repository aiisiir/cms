<?php

namespace App\Rendering;

use App\Models\{Locale, Module, Page, Record, Template};
use App\Support\{AssetBundle, CspNonce, TemplateHead, TemplateParts};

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
    public function render(Page $page, ?Record $record = null, ?Module $module = null, ?int $archivePage = null): array
    {
        // The layout of this kind of page: a content or archive page uses the page's own layout for it, which is the home layout until the page has one of its own.
        $variant = $record !== null ? 'content' : ($archivePage !== null ? 'archive' : 'home');
        $framing = $page->templateFor($variant);
        // A page without a template gets the raw layout: just its own content in <main>.
        $template = $framing ?? new Template(['html' => '<main>[{PART_content}][{RECORD}][{ARCHIVE}]</main>']);
        $locale = Locale::query()->where(['site_id' => $page->site_id, 'code' => $page->language])->first();
        $calendar = $locale?->calendar ?? 'gregorian';

        $parts = [];
        $context = new RenderContext;
        $framing === null && $parts['content'] = (string) $this->modules->expand($page->content, $page, $calendar, $context);
        foreach ($page->placementsFor($variant)->with('module.view')->get() as $placement) {
            $module = $placement->module;
            if ($module === null || ! $module->is_enabled || ! in_array($placement->part_key, $template->parts, true)) {
                continue;
            }
            $html = $this->modules->render($module, $page, $calendar, $context);
            $html === null || $parts[$placement->part_key] = ($parts[$placement->part_key] ?? '').$html;
        }

        // A content page fills [{RECORD}] and an archive page [{ARCHIVE}], both with the views of the module they belong to.
        $slots = [
            'RECORD' => $record && $module ? $this->modules->renderRecord($module, $record, $page, $calendar, $context) : null,
            'ARCHIVE' => $archivePage && $module ? $this->modules->renderArchive($module, $page, $calendar, $archivePage, $context) : null,
        ];
        $body = TemplateParts::fill((string) $template->html, $parts, array_filter($slots, fn ($h) => $h !== null));
        $nonce = $this->nonce->value;
        $viewCss = implode("\n", $context->css);
        $viewJs = implode("\n", $context->js);
        $link = fn (?string $u) => $u ? '<link rel="stylesheet" href="'.$u."\">\n" : '';
        $script = fn (?string $u) => $u ? '<script src="'.$u."\" defer></script>\n" : '';

        if ($template->mode === 'document') {
            // The template is the whole page and its author owns everything in it (title, SEO, Open Graph, css, js).
            // Only what the modules' views need is added, so the modules still look and work right.
            $document = $this->before($body, '</head>', $link(AssetBundle::url($viewCss, 'css')), false);
            $document = $this->before($document, '</body>', $script(AssetBundle::url($viewJs, 'js')), true);

            return ['lang' => $page->language, 'dir' => $locale?->direction ?? 'ltr', 'title' => ($record ?? $page)->title ?: ($record ?? $page)->name, 'headHtml' => '', 'endHtml' => '', 'document' => $this->nonce->stamp($document), 'body' => '', 'nonce' => $nonce, 'errors' => $context->errors];
        }

        // Mode body: the CMS builds <head> from the head items (page items override the template's) and the css/js.
        $head = TemplateHead::render(TemplateHead::merge(TemplateHead::merge($template->head_items, $page->head_items), $record?->head_items), $nonce);
        // Title: a title item wins, then the record's (on a content page) or the page's own title, then the name.
        $title = $head['title'] ?? (($record ?? $page)->title ?: ($record ?? $page)->name);
        $css = implode("\n", array_filter([$viewCss, ...($template->css_enabled ?? true ? [(string) $template->css] : [])], 'strlen'));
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

    /**
     * The print page of a record: the module's print view alone in a bare document (no template), kept out of search results.
     *
     * @return array{lang: string, dir: string, title: string, headHtml: string, endHtml: string, document: ?string, body: string, nonce: string, errors: list<array<string, mixed>>}
     */
    public function renderPrint(Page $page, Record $record, Module $module): array
    {
        $locale = Locale::query()->where(['site_id' => $page->site_id, 'code' => $page->language])->first();
        $context = new RenderContext;
        $body = $this->modules->renderRecord($module, $record, $page, $locale?->calendar ?? 'gregorian', $context, 'print') ?? '';

        return $this->bare($page->language, $locale?->direction ?? 'ltr', $record->title ?: $record->name, $body, $context, '<meta name="robots" content="noindex">'."\n");
    }

    /** The shell variables for a bare page: only the given body, plus the context's css/js as bundles. */
    public function bare(string $lang, string $dir, string $title, string $body, RenderContext $context, string $head = ''): array
    {
        $css = AssetBundle::url(implode("\n", $context->css), 'css');
        $js = AssetBundle::url(implode("\n", $context->js), 'js');

        return [
            'lang' => $lang, 'dir' => $dir, 'title' => $title, 'document' => null,
            'headHtml' => $head.($css ? '<link rel="stylesheet" href="'.$css."\">\n" : ''),
            'endHtml' => $js ? '<script src="'.$js."\" defer></script>\n" : '',
            'body' => $this->nonce->stamp($body), 'nonce' => $this->nonce->value, 'errors' => $context->errors,
        ];
    }

    private function before(string $html, string $closing, string $insert, bool $last): string
    {
        $pos = $last ? strripos($html, $closing) : stripos($html, $closing);

        return $pos === false ? $html.$insert : substr($html, 0, $pos).$insert.substr($html, $pos);
    }
}
