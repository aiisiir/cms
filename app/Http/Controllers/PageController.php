<?php

namespace App\Http\Controllers;

use App\Enums\Status;
use App\Models\{Page, Record, Site};
use App\Rendering\PageRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * Public pages: GET /{language}/{slug}. A bare /{language} shows the language's home page (pages.is_home, chosen in the panel);
 * the home page's own slug URL redirects there so one page never has two addresses.
 * Only published pages are served (a page without a template uses the raw layout); everything else is a plain 404.
 *
 * Routes: routes/web.php.  Calls: PageRenderer.  Renders: resources/views/site/document.blade.php.
 */
class PageController extends Controller
{
    public function root(): RedirectResponse
    {
        $language = Site::query()->whereKey(Site::defaultId())->value('default_language');
        abort_if($language === null, 404);

        return redirect('/'.$language, 301);
    }

    public function show(PageRenderer $renderer, string $language, ?string $slug = null): Response|RedirectResponse
    {
        $page = Page::query()->with('template')
            ->where(['site_id' => Site::defaultId(), 'language' => $language, 'status' => Status::Published])
            ->when($slug === null, fn ($q) => $q->where('is_home', true), fn ($q) => $q->where('slug', $slug))
            ->firstOrFail();

        return $slug !== null && $page->is_home ? redirect('/'.$language, 301) : response()->view('site.document', $renderer->render($page));
    }

    /**
     * Content page: GET /{language}/{slug}/{record}. The record must be published, in this language, meant for its own page
     * (not an external link) and in a collection that an enabled module of THIS page reads; anything else is a plain 404.
     * shortcut: a module's category choice is not checked here (the record stays published content), add it if categories ever mean "private".
     */
    public function record(PageRenderer $renderer, string $language, string $slug, string $recordSlug): Response
    {
        $page = Page::query()->with('template')->where(['site_id' => Site::defaultId(), 'language' => $language, 'status' => Status::Published, 'slug' => $slug])->firstOrFail();
        $collections = $page->placements()->with('module')->get()->map->module->filter(fn ($m) => $m?->is_enabled && $m->collection_id)->pluck('collection_id');
        $record = Record::query()->with('collection.detailView')->forLanguage($language)->where(['slug' => $recordSlug, 'link_mode' => 'detail'])->whereIn('collection_id', $collections)->firstOrFail();

        return response()->view('site.document', $renderer->render($page, $record));
    }
}
