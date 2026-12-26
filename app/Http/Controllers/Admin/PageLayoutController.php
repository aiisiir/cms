<?php

namespace App\Http\Controllers\Admin;

use App\Services\TemplateModules;
use App\Admin\{CategoryOptions, PageLayout};
use App\Http\Controllers\Controller;
use App\Models\{Module, ModulePlacement, ModuleView, Page, Template};
use App\Modules\ModuleRegistry;
use App\Services\{ModuleScaffold, PageCopier};
use Illuminate\Http\{JsonResponse, RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, DB, Gate};
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Arranging the modules of one page: add a module to a part, drag it within/between parts, remove it, and
 * rescue modules whose part the template lost. Nothing here deletes a module, only its place on this page.
 *
 * Routes: routes/web.php (admin/pages/{page}/layout...), permission pages.manage.
 * Renders: resources/views/admin/pages/layout.blade.php, data from App\Admin\PageLayout.
 * Drag & drop is public/admin/admin.js ([data-sortable]); it sends the whole arrangement to reorder().
 */
class PageLayoutController extends Controller
{
    public function show(Page $page): View
    {
        $page->load('template');
        $layout = PageLayout::build($page);
        $templates = Template::query()->orderBy('title')->get(['id', 'title', 'parts', 'layout']);
        $used = collect($layout['parts'])->filter()->keys();

        return view('admin.pages.layout', [
            'page' => $page,
            'layout' => $layout,
            'categoryOptions' => CategoryOptions::leaves(),
            // template id => the parts holding modules that this template lacks (they would become "ناپیدا")
            'impact' => $templates->mapWithKeys(fn ($t) => [$t->id => $used->reject(fn ($k) => in_array($k, $t->parts ?? [], true))->values()->all()]),
            'modules' => Module::query()->orderBy('title')->get(['id', 'title', 'type_key']),
            'types' => ModuleRegistry::all(),
            'views' => ModuleView::query()->orderBy('title')->get(['id', 'title', 'module_type']),
            'templates' => $templates,
        ]);
    }

    /**
     * Puts a module at the end of a part: an existing one (module_id; the same module may be added again) or a NEW one
     * of a chosen type (type_key; it is created here, with the type's defaults, so it needs modules.manage).
     */
    public function store(Request $request, Page $page, ModuleScaffold $scaffold): RedirectResponse
    {
        $data = $request->validate([
            'part_key' => ['required', 'string'],
            'module_id' => ['required_without:type_key', 'nullable', 'integer', 'exists:modules,id'],
            'type_key' => ['required_without:module_id', 'nullable', Rule::in(array_keys(ModuleRegistry::all()))],
        ]);
        ($data['type_key'] ?? null) && Gate::authorize('modules.manage');

        DB::transaction(function () use ($page, $data, $scaffold): void {
            $page = Page::query()->with('template')->lockForUpdate()->findOrFail($page->id);
            in_array($data['part_key'], $page->template?->parts ?? [], true) || throw ValidationException::withMessages(['part_key' => 'این بخش در قالب صفحه نیست.']);
            $type = ($data['type_key'] ?? null) ? ModuleRegistry::get($data['type_key']) : null;
            $new = $type
                ? Module::create(['type_key' => $type->key, 'title' => $type->label.' — '.($page->title ?: $page->name).' / '.$data['part_key'], 'record_limit' => $type->defaultLimit, 'created_by' => Auth::id(), 'updated_by' => Auth::id()])
                : null;
            $new && $scaffold->apply($new, $page);
            $moduleId = $new?->id ?? $data['module_id'];
            ModulePlacement::create(['page_id' => $page->id, 'part_key' => $data['part_key'], 'module_id' => $moduleId, 'position' => (int) ModulePlacement::where(['page_id' => $page->id, 'part_key' => $data['part_key']])->max('position') + 1]);
        });

        return back()->with('status', 'ماژول اضافه شد.');
    }

    /** A new module with this one's settings and categories, placed at the end of the same part. */
    public function duplicate(Page $page, ModulePlacement $placement, PageCopier $copier): RedirectResponse
    {
        abort_unless($placement->page_id === $page->id, 404);
        Gate::authorize('modules.manage');
        DB::transaction(function () use ($page, $placement, $copier): void {
            $clone = $copier->cloneModule($placement->module);
            $clone->update(['title' => $clone->title.' (کپی)']);
            ModulePlacement::create(['page_id' => $page->id, 'part_key' => $placement->part_key, 'module_id' => $clone->id, 'position' => (int) ModulePlacement::where(['page_id' => $page->id, 'part_key' => $placement->part_key])->max('position') + 1]);
        });

        return back()->with('status', 'ماژول تکثیر شد (نسخهٔ مستقل).');
    }

    /** The template of this page, chosen on the layout screen (none = the raw layout). Placements of parts the new template lacks become "ناپیدا". */
    public function template(Request $request, Page $page): RedirectResponse
    {
        $data = $request->validate(['template_id' => ['nullable', 'integer', 'exists:templates,id'], 'module_mode' => ['nullable', Rule::in(['rebuild', 'keep', 'none'])]]);
        $page->update(['template_id' => $data['template_id'] ?? null]);
        $page->template && app(TemplateModules::class)->apply($page->template, $page, $request->input('module_mode', 'keep'));

        return back()->with('status', 'قالب صفحه تغییر کرد.');
    }

    /**
     * Saves the arrangement made by drag & drop: {"hero": [placementId, ...], "footer": [...]}.
     * Every id must belong to this page and every part must exist in its template; all or nothing.
     */
    public function reorder(Request $request, Page $page): JsonResponse
    {
        $order = $request->validate(['order' => ['required', 'array'], 'order.*' => ['array'], 'order.*.*' => ['integer']])['order'];

        DB::transaction(function () use ($page, $order): void {
            $page = Page::query()->with('template')->lockForUpdate()->findOrFail($page->id);
            $own = ModulePlacement::where('page_id', $page->id)->pluck('id')->all();
            foreach ($order as $part => $ids) {
                in_array($part, $page->template?->parts ?? [], true) || throw ValidationException::withMessages(['order' => "Unknown part {$part}."]);
                foreach (array_values($ids) as $position => $id) {
                    in_array($id, $own, true) || throw ValidationException::withMessages(['order' => 'Unknown placement.']);
                    ModulePlacement::whereKey($id)->update(['part_key' => $part, 'position' => $position]);
                }
            }
        });

        return response()->json(['ok' => true]);
    }

    /** Takes the module off THIS page only. */
    public function destroy(Page $page, ModulePlacement $placement): RedirectResponse
    {
        abort_unless($placement->page_id === $page->id, 404);
        $placement->delete();

        return back()->with('status', 'ماژول از این صفحه برداشته شد.');
    }

    /** Moves a hidden placement into a part that exists (see ModulePlacement::moveToPart). */
    public function move(Request $request, Page $page, ModulePlacement $placement): RedirectResponse
    {
        abort_unless($placement->page_id === $page->id, 404);
        $part = $request->validate(['part_key' => ['required', 'string']])['part_key'];

        try {
            $placement->moveToPart($part);
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages(['part_key' => 'این بخش در قالب صفحه نیست.']);
        }

        return back()->with('status', 'ماژول به بخش جدید رفت.');
    }
}
