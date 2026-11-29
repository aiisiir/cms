<?php

namespace App\Http\Controllers\Admin;

use App\Admin\PageLayout;
use App\Http\Controllers\Controller;
use App\Models\{Module, ModulePlacement, Page, Site};
use Illuminate\Http\{JsonResponse, RedirectResponse, Request};
use Illuminate\Support\Facades\DB;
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

        return view('admin.pages.layout', [
            'page' => $page,
            'layout' => PageLayout::build($page),
            'modules' => Module::query()->orderBy('title')->get(['id', 'title', 'type_key']),
        ]);
    }

    /** Adds a module at the end of a part. The same module may be added again (also to the same part). */
    public function store(Request $request, Page $page): RedirectResponse
    {
        $data = $request->validate([
            'part_key' => ['required', 'string'],
            'module_id' => ['required', 'integer', 'exists:modules,id'],
        ]);

        DB::transaction(function () use ($page, $data): void {
            $page = Page::query()->with('template')->lockForUpdate()->findOrFail($page->id);
            in_array($data['part_key'], $page->template?->parts ?? [], true) || throw ValidationException::withMessages(['part_key' => 'این بخش در قالب صفحه نیست.']);
            ModulePlacement::create($data + ['page_id' => $page->id, 'position' => (int) ModulePlacement::where(['page_id' => $page->id, 'part_key' => $data['part_key']])->max('position') + 1]);
        });

        return back()->with('status', 'ماژول اضافه شد.');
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
