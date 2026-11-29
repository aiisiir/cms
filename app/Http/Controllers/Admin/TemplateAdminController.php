<?php

namespace App\Http\Controllers\Admin;

use App\Admin\{ListFilter, RevisionList};
use App\Http\Controllers\Controller;
use App\Models\{Page, Site, Template};
use App\Rendering\{ModuleData, PageRenderer};
use Illuminate\Http\{RedirectResponse, Request, Response};
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\{Rule, ValidationException};
use Illuminate\View\View;

/**
 * Page templates (layouts with [{PART_x}] placeholders). Super admin only (templates.manage): this is code.
 * List/search (also over the markup), create, edit with history, duplicate, delete (refused while a page uses it), preview.
 * Renders: resources/views/admin/templates/{index,form}.blade.php.
 */
class TemplateAdminController extends Controller
{
    public function index(Request $request): View
    {
        $query = ListFilter::apply(Template::query()->withCount('pages'), $request, ['title', 'name', 'html', 'head', 'css', 'js'], [], ['id', 'title', 'name']);

        return view('admin.templates.index', ['templates' => $query->paginate(30)->withQueryString()]);
    }

    public function create(): View
    {
        return $this->form(new Template);
    }

    public function store(Request $request): RedirectResponse
    {
        $t = $this->save($request, new Template);

        return redirect()->route('admin.templates.edit', $t)->with('status', 'قالب ساخته شد.');
    }

    public function edit(Template $template): View
    {
        return $this->form($template);
    }

    public function update(Request $request, Template $template): RedirectResponse
    {
        $this->save($request, $template);

        return back()->with('status', 'ذخیره شد.');
    }

    public function duplicate(Template $template): RedirectResponse
    {
        return redirect()->route('admin.templates.edit', $template->duplicate())->with('status', 'کپی ساخته شد.');
    }

    public function destroy(Template $template): RedirectResponse
    {
        // Trashed pages still hold the template (foreign key), so they count too.
        $pages = Page::withTrashed()->where('template_id', $template->id)->get();
        if ($pages->isNotEmpty()) {
            return back()->withErrors(['delete' => 'حذف نمی‌شود، چون این صفحه‌ها از آن استفاده می‌کنند: '.$pages->map(fn ($p) => ($p->title ?: $p->name).($p->trashed() ? ' (در زباله‌دان)' : ''))->implode('، ').'.']);
        }
        $template->delete();

        return redirect()->route('admin.templates')->with('status', 'قالب حذف شد.');
    }

    public function restore(Template $template, int $version): RedirectResponse
    {
        $template->restoreRevision($version);

        return back()->with('status', "نسخهٔ {$version} بازگردانده شد.");
    }

    /** The saved template around a chosen page's content (?page=id) or around empty parts; never saves anything. */
    public function preview(Request $request, Template $template, PageRenderer $renderer): Response
    {
        $source = Page::query()->find($request->query('page'));
        $page = $source ?? new Page(['site_id' => Site::defaultId(), 'language' => Site::query()->whereKey(Site::defaultId())->value('default_language'), 'name' => 'preview']);
        $page->setRelation('template', $template);

        return response()->view('site.document', $renderer->render($page));
    }

    private function form(Template $template): View
    {
        return view('admin.templates.form', [
            'template' => $template,
            'revisions' => $template->exists ? RevisionList::for($template) : [],
            'links' => collect($template->external_links ?? [])->map(fn ($l) => trim(($l['type'] ?? '').' '.($l['href'] ?? $l['src'] ?? '').(! empty($l['defer']) ? ' defer' : '')))->implode("\n"),
            'pages' => Page::query()->orderBy('title')->limit(100)->get(['id', 'title', 'name']),
        ]);
    }

    private function save(Request $request, Template $template): Template
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9][a-z0-9_-]*$/', Rule::unique('templates', 'name')->where('site_id', Site::defaultId())->ignore($template->id)],
            'html' => ['required', 'string'],
            'head' => ['nullable', 'string'],
            'css' => ['nullable', 'string'],
            'js' => ['nullable', 'string'],
            'external_links' => ['nullable', 'string', 'max:4000'],
        ]);
        $data['external_links'] = $this->parseLinks((string) ($data['external_links'] ?? ''));

        return tap($template->fill($data + ['updated_by' => Auth::id()] + ($template->exists ? [] : ['created_by' => Auth::id()])))->save();
    }

    /**
     * One link per line: "style https://x/a.css" or "script https://x/a.js defer". A bad line is an error, not silently dropped.
     *
     * @return list<array<string, mixed>>
     */
    private function parseLinks(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/', trim($text)) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }
            [$type, $url, $flag] = array_pad(preg_split('/\s+/', trim($line)), 3, null);
            if (! in_array($type, ['style', 'script'], true) || ModuleData::safeUrl($url) === null) {
                throw ValidationException::withMessages(['external_links' => "خط نامعتبر: «{$line}». شکل درست: style https://... یا script https://... defer"]);
            }
            $out[] = $type === 'style' ? ['type' => 'style', 'href' => $url] : ['type' => 'script', 'src' => $url, 'defer' => $flag === 'defer'];
        }

        return $out;
    }
}
