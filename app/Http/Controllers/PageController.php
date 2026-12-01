<?php

namespace App\Http\Controllers;

use App\Enums\Status;
use App\Models\{Module, Page, Record, Site};
use App\Rendering\ModuleData;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
     * (not an external link) and in a category chosen by an enabled module placed on THIS page; that module's content view
     * prints it where the template has [{RECORD}]. Anything else is a plain 404.
     */
    public function record(PageRenderer $renderer, string $language, string $slug, string $recordSlug): Response
    {
        [$page, $record, $module] = $this->recordOf($language, $slug, $recordSlug);

        return response()->view('site.document', $renderer->render($page, $record, $module));
    }

    /** Print page: GET /{language}/{slug}/{record}/print, the same record with the module's print view alone (no template). */
    public function print(PageRenderer $renderer, string $language, string $slug, string $recordSlug): Response
    {
        [$page, $record, $module] = $this->recordOf($language, $slug, $recordSlug);

        return response()->view('site.document', $renderer->renderPrint($page, $record, $module));
    }

    /**
     * Archive page: GET /{language}/{slug}/archive/{module}?page=n. The module must be enabled, placed on this page and have its archive
     * switched on; its archive view prints the records where the template has [{ARCHIVE}]. A page number outside 1..last is a 404.
     */
    public function archive(PageRenderer $renderer, Request $request, string $language, string $slug, int $module): Response
    {
        $page = $this->page($language, $slug);
        $module = $this->modulesOf($page)->firstWhere('id', $module);
        abort_if($module === null || ! $module->archive_enabled, 404);
        $number = filter_var($request->query('page', 1), FILTER_VALIDATE_INT);
        abort_if($number === false || $number < 1 || $number > ModuleData::archiveLastPage($module, $page), 404);

        return response()->view('site.document', $renderer->render($page, module: $module, archivePage: $number));
    }

    private function page(string $language, string $slug): Page
    {
        return Page::query()->with('template')->where(['site_id' => Site::defaultId(), 'language' => $language, 'status' => Status::Published, 'slug' => $slug])->firstOrFail();
    }

    /** @return Collection<int, Module> the enabled modules placed on the page */
    private function modulesOf(Page $page): Collection
    {
        return $page->placements()->with('module.contentView', 'module.printView', 'module.archiveView')->get()->map->module->filter(fn ($m) => $m?->is_enabled)->unique('id');
    }

    /** @return array{0: Page, 1: Record, 2: Module} */
    private function recordOf(string $language, string $slug, string $recordSlug): array
    {
        $page = $this->page($language, $slug);
        $record = Record::query()->forLanguage($language)->where(['slug' => $recordSlug, 'link_mode' => 'detail'])->firstOrFail();
        $ids = $record->categories()->pluck('categories.id');
        $module = $this->modulesOf($page)->first(fn (Module $m) => $m->categories()->whereIn('categories.id', $ids)->exists());
        abort_if($module === null, 404);

        return [$page, $record, $module];
    }
}
