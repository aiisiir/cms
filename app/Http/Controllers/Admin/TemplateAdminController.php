<?php

namespace App\Http\Controllers\Admin;

use App\Services\TemplateModules;
use App\Support\TemplateLayout;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Arr;
use App\Admin\{ListFilter, RevisionList, Siblings};
use App\Http\Controllers\Controller;
use App\Models\{Page, Site, Template};
use App\Rendering\PageRenderer;
use App\Support\TemplateHead;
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
        $query = ListFilter::apply(Template::query()->withCount('pages'), $request, ['title', 'name', 'html', 'head_items', 'css', 'js'], [], ['id', 'title', 'name']);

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
            'siblings' => Siblings::templates(),
            'template' => $template,
            'revisions' => $template->exists ? RevisionList::for($template) : [],
            'headRows' => TemplateHead::toRows($template->head_items),
            'pages' => Page::query()->orderBy('title')->limit(100)->get(['id', 'title', 'name']),
        ]);
    }

    private function save(Request $request, Template $template): Template
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:100'],
            'mode' => ['required', Rule::in(Template::MODES)],
            'html' => ['required_unless:mode,json', 'nullable', 'string'],
            'layout' => ['nullable', 'string'],
            'confirm_risky' => ['nullable', 'boolean'],
            'module_mode' => ['nullable', Rule::in(['rebuild', 'keep', 'none'])],
            'head_items' => ['nullable', 'array', 'max:60'],
            'head_items.*' => ['array'],
            'css' => ['nullable', 'string'],
            'js' => ['nullable', 'string'],
        ]);
        try {
            $data['head_items'] = TemplateHead::fromRows($data['head_items'] ?? []);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['head_items' => $e->getMessage()]);
        }
        $layout = null;
        if ($data['mode'] === 'json') { // page builder: the html is generated from the JSON and cannot be written by hand
            try {
                $layout = TemplateLayout::parse(trim((string) ($data['layout'] ?? '')) ?: TemplateLayout::STARTER);
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['layout' => $e->getMessage()]);
            }
            $data['html'] = TemplateLayout::html($layout);
            $risky = TemplateLayout::risky($layout);
            $pages = $template->exists && TemplateLayout::modules($layout) !== [] ? $template->pages()->count() : 0;
            if (($risky && ! $request->boolean('confirm_risky')) || ($pages && ! $request->filled('module_mode'))) { // ask first, the form shows the questions
                throw new HttpResponseException(back()->withInput()->with('layout_ask', ['risky' => $risky, 'pages' => $pages]));
            }
        }
        $data['layout'] = $layout;
        $data['layout_css'] = $request->boolean('layout_css');
        $data['css_enabled'] = $request->boolean('css_enabled');
        $data['js_enabled'] = $request->boolean('js_enabled');

        $template->fill(Arr::except($data, ['confirm_risky', 'module_mode']) + ['updated_by' => Auth::id()] + ($template->exists ? [] : ['created_by' => Auth::id()]))->save();
        if ($layout && $request->filled('module_mode')) {
            $template->pages->each(fn ($page) => app(TemplateModules::class)->apply($template, $page, $request->input('module_mode')));
        }

        return $template;
    }
}
