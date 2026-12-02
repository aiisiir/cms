<?php

namespace App\Http\Controllers\Admin;

use App\Admin\PageLayout;
use App\Http\Controllers\Controller;
use App\Models\{Module, ModulePlacement, Page, Template};
use Illuminate\Http\{JsonResponse, RedirectResponse, Request};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Arranging the modules of one page: add a module to a part, drag it within/between parts, remove it, and
 * rescue modules whose part the template lost. Nothing here deletes a module, only its place on this page.
 * A page has three layouts (Page::VARIANTS): home (the page itself) and the content and archive pages of its modules. The last two
 * are the home layout until the page gets its own (independent(): a template of its own + a copy of the home placements); reset() undoes that.
 *
 * Routes: routes/web.php (admin/pages/{page}/layout...), permission pages.manage.
 * Renders: resources/views/admin/pages/layout.blade.php, data from App\Admin\PageLayout.
 * Drag & drop is public/admin/admin.js ([data-sortable]); it sends the whole arrangement to reorder().
 */
class PageLayoutController extends Controller
{
    public function show(Page $page, string $variant = 'home'): View
    {
        abort_unless(in_array($variant, Page::VARIANTS, true), 404);

        return view('admin.pages.layout', [
            'page' => $page,
            'variant' => $variant,
            'independent' => $page->isIndependent($variant),
            'layout' => PageLayout::build($page, $variant),
            'modules' => Module::query()->orderBy('title')->get(['id', 'title', 'type_key']),
            'templates' => Template::query()->orderBy('title')->get(['id', 'title', 'name']),
        ]);
    }

    /** Gives the content or archive pages their own layout: a template (the page's by default) and a copy of the home placements that fit it. */
    public function independent(Request $request, Page $page, string $variant): RedirectResponse
    {
        abort_unless(in_array($variant, ['content', 'archive'], true), 404);
        $data = $request->validate(['template_id' => ['required', 'integer', 'exists:templates,id']]);

        DB::transaction(function () use ($page, $variant, $data): void {
            $page = Page::query()->lockForUpdate()->findOrFail($page->id);
            $parts = Template::query()->findOrFail($data['template_id'])->parts;
            $page->update([$variant.'_template_id' => $data['template_id']]);
            ModulePlacement::where(['page_id' => $page->id, 'variant' => $variant])->delete();
            foreach (ModulePlacement::where(['page_id' => $page->id, 'variant' => 'home'])->whereIn('part_key', $parts)->get() as $p) {
                ModulePlacement::create(['page_id' => $page->id, 'variant' => $variant, 'part_key' => $p->part_key, 'module_id' => $p->module_id, 'position' => $p->position]);
            }
        });

        return redirect()->route('admin.pages.layout.variant', [$page, $variant])->with('status', 'چیدمان مستقل ساخته شد (کپی از خانه).');
    }

    /** Back to using the home layout for the content or archive pages; their own placements are removed (modules are untouched). */
    public function reset(Page $page, string $variant): RedirectResponse
    {
        abort_unless(in_array($variant, ['content', 'archive'], true), 404);

        DB::transaction(function () use ($page, $variant): void {
            ModulePlacement::where(['page_id' => $page->id, 'variant' => $variant])->delete();
            $page->update([$variant.'_template_id' => null]);
        });

        return redirect()->route('admin.pages.layout.variant', [$page, $variant])->with('status', 'این صفحه‌ها دوباره از چیدمان خانه استفاده می‌کنند.');
    }

    /** Adds a module at the end of a part. The same module may be added again (also to the same part). */
    public function store(Request $request, Page $page): RedirectResponse
    {
        $data = $request->validate([
            'part_key' => ['required', 'string'],
            'module_id' => ['required', 'integer', 'exists:modules,id'],
            'variant' => ['nullable', Rule::in(Page::VARIANTS)],
        ]) + ['variant' => 'home'];

        DB::transaction(function () use ($page, $data): void {
            $page = Page::query()->lockForUpdate()->findOrFail($page->id);
            // A content/archive layout that is not independent is the home layout: nothing to add to there.
            $page->isIndependent($data['variant']) || throw ValidationException::withMessages(['part_key' => 'ابتدا چیدمان مستقل بسازید.']);
            in_array($data['part_key'], $page->templateFor($data['variant'])?->parts ?? [], true) || throw ValidationException::withMessages(['part_key' => 'این بخش در قالب صفحه نیست.']);
            ModulePlacement::create($data + ['page_id' => $page->id, 'position' => (int) ModulePlacement::where(['page_id' => $page->id, 'variant' => $data['variant'], 'part_key' => $data['part_key']])->max('position') + 1]);
        });

        return back()->with('status', 'ماژول اضافه شد.');
    }

    /**
     * Saves the arrangement made by drag & drop: {"hero": [placementId, ...], "footer": [...]}.
     * Every id must belong to this page and every part must exist in its template; all or nothing.
     */
    public function reorder(Request $request, Page $page): JsonResponse
    {
        $request->validate(['order' => ['required', 'array'], 'order.*' => ['array'], 'order.*.*' => ['integer'], 'variant' => ['nullable', Rule::in(Page::VARIANTS)]]);
        $order = $request->input('order');
        $variant = $request->input('variant', 'home');

        DB::transaction(function () use ($page, $order, $variant): void {
            $page = Page::query()->lockForUpdate()->findOrFail($page->id);
            $own = ModulePlacement::where(['page_id' => $page->id, 'variant' => $variant])->pluck('id')->all();
            foreach ($order as $part => $ids) {
                in_array($part, $page->templateFor($variant)?->parts ?? [], true) || throw ValidationException::withMessages(['order' => "Unknown part {$part}."]);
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
