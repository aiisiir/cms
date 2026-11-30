<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{Collection, Module, ModuleView, Site};
use App\Modules\ModuleRegistry;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Collections: the named lists records live in (News, Footer links, Contact channels ...).
 * Renders: resources/views/admin/collections/index.blade.php (the list and the "new collection" form).
 * Needs records.manage.
 * Effects: records and modules point at a collection by its ID, so renaming it (title, name, data type) changes nothing for them.
 * A collection that still has records, or that a module reads, cannot be deleted (RESTRICT); the screen says what blocks it.
 */
class CollectionAdminController extends Controller
{
    public function index(): View
    {
        return view('admin.collections.index', ['collections' => Collection::query()->withCount('records')->orderBy('title')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_-]+$/', Rule::unique('collections', 'name')->where('site_id', Site::defaultId())],
            'type_key' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_-]+$/'],
        ]);
        Collection::create($data);

        return back()->with('status', 'مجموعه ساخته شد.');
    }

    public function edit(Collection $collection): View
    {
        return view('admin.collections.edit', ['collection' => $collection, 'records' => $collection->records()->count(), 'modules' => Module::where('collection_id', $collection->id)->count(), 'detailViews' => ModuleView::where('module_type', ModuleRegistry::RECORD_PAGE)->orderBy('title')->get(['id', 'title'])]);
    }

    public function update(Request $request, Collection $collection): RedirectResponse
    {
        $collection->update($request->validate([
            'title' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_-]+$/', Rule::unique('collections', 'name')->where('site_id', Site::defaultId())->ignore($collection->id)],
            'type_key' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_-]+$/'],
            'detail_view_id' => ['nullable', Rule::exists('views', 'id')->where('module_type', ModuleRegistry::RECORD_PAGE)],
        ]) + ['detail_view_id' => null]);

        return back()->with('status', 'ذخیره شد.');
    }

    public function destroy(Collection $collection): RedirectResponse
    {
        // Trashed rows count too: the foreign key still holds them until they are purged.
        $records = $collection->records()->withTrashed()->orderBy('id')->limit(10)->get();
        $modules = Module::withTrashed()->where('collection_id', $collection->id)->orderBy('id')->get();
        if ($records->isNotEmpty() || $modules->isNotEmpty()) {
            $label = fn ($m) => ($m->title ?: $m->name).($m->trashed() ? ' (در زباله‌دان)' : '');
            $parts = [];
            foreach ($modules as $m) {
                $pages = \App\Models\ModulePlacement::where('module_id', $m->id)->with('page')->get()->map(fn ($p) => $p->page?->title ?: $p->page?->name)->filter()->unique()->implode('، ');
                $parts[] = 'ماژول «'.$label($m).'»'.($pages !== '' ? " (در صفحه‌های: {$pages})" : '');
            }
            if ($records->isNotEmpty()) {
                $total = $collection->records()->withTrashed()->count();
                $parts[] = 'رکوردها: '.$records->map($label)->implode('، ').($total > $records->count() ? " و ".($total - $records->count()).' مورد دیگر' : '');
            }

            return back()->withErrors(['delete' => 'حذف نمی‌شود، چون هنوز این‌ها به آن وابسته‌اند — '.implode(' ؛ ', $parts).'. ابتدا آن‌ها را جابه‌جا یا حذف کنید (موردهای زباله‌دان را هم باید حذف نهایی کرد).']);
        }
        $collection->delete();

        return redirect()->route('admin.collections')->with('status', 'مجموعه حذف شد.');
    }
}
