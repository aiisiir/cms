<?php

namespace App\Http\Controllers;

use App\Enums\Status;
use App\Models\{Page, Site};
use App\Rendering\PageRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * Public pages: GET /{language}/{slug}. A bare /{language} shows the page whose slug is "home".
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

    public function show(PageRenderer $renderer, string $language, string $slug = 'home'): Response
    {
        $page = Page::query()->with('template')
            ->where(['site_id' => Site::defaultId(), 'language' => $language, 'slug' => $slug, 'status' => Status::Published])
            ->firstOrFail();
        abort_if($page->template === null, 404);

        return response()->view('site.document', $renderer->render($page));
    }
}
