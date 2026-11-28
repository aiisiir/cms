<?php

namespace App\Http\Controllers;

use App\Enums\Status;
use App\Models\{Page, Site};
use App\Rendering\PageRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * Public pages: GET /{language}/{slug}. A bare /{language} shows the language's home page (pages.is_home, chosen in the panel);
 * the home page's own slug URL redirects there so one page never has two addresses.
 * Only published pages with a template are served; everything else is a plain 404.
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
        abort_if($page->template === null, 404);

        return $slug !== null && $page->is_home ? redirect('/'.$language, 301) : response()->view('site.document', $renderer->render($page));
    }
}
