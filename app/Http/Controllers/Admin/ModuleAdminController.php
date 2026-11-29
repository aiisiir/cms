<?php

namespace App\Http\Controllers\Admin;

use App\Admin\{CategoryOptions, ListFilter};
use App\Http\Controllers\Controller;
use App\Models\{Collection, Module, ModuleView, Site};
use App\Modules\ModuleRegistry;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Validation\{Rule, ValidationException};
use Illuminate\View\View;

/**
 * Modules: a type + a record source (collection, optional leaf-category filter) + a view. Where a module
 * appears is decided on each page's layout screen; this screen never touches placements.
 * Delete = trash (restorable); the message lists the pages it is placed on. Permission modules.manage.
 * Renders: resources/views/admin/modules/{index,form}.blade.php.
 */
class ModuleAdminController extends Controller
{
    public function index(Request $request): View
    {
        $types = array_keys(ModuleRegistry::all());
        $query = ListFilter::apply(Module::query()->withCount('placements'), $request, ['title'], ['type_key' => $types], ['id', 'title', 'type_key']);

        return view('admin.modules.index', ['modules' => $query->paginate(30)->withQueryString(), 'types' => $types]);
    }

    public function create(): View
    {
        return $this->form(new Module);
    }

    public function store(Request $request): RedirectResponse
    {
        return redirect()->route('admin.modules.edit', $this->save($request, new Module))->with('status', 'ماژول ساخته شد. «کد جاسازی» را می‌توانید در محتوا بگذارید.');
    }

    public function edit(Module $module): View
    {
        return $this->form($module);
    }

    public function update(Request $request, Module $module): RedirectResponse
    {
        $this->save($request, $module);

        return back()->with('status', 'ذخیره شد.');
    }

    public function destroy(Module $module): RedirectResponse
    {
        $module->delete();

        return redirect()->route('admin.modules')->with('status', 'ماژول به زباله‌دان رفت؛ جایگاه‌هایش در صفحه‌ها پنهان می‌ماند و با بازگردانی برمی‌گردد.');
    }

    private function form(Module $module): View
    {
        return view('admin.modules.form', [
            'module' => $module,
            'types' => array_keys(ModuleRegistry::all()),
            'collections' => Collection::query()->orderBy('title')->get(['id', 'title']),
            'views' => ModuleView::query()->orderBy('title')->get(['id', 'title', 'module_type']),
            'categoryOptions' => CategoryOptions::leaves(),
            'categoryIds' => $module->exists ? $module->categories()->pluck('categories.id')->all() : [],
            'pages' => $module->exists ? $module->placements()->with('page:id,title,name')->get()->pluck('page')->filter()->unique('id') : collect(),
        ]);
    }

    /** Validates and writes the module and its category filter in ONE transaction. */
    private function save(Request $request, Module $module): Module
    {
        $data = $request->validate([
            // The type is chosen once: changing it later could leave a view made for another type.
            'type_key' => [$module->exists ? 'prohibited' : 'required', Rule::in(array_keys(ModuleRegistry::all()))],
            'title' => ['nullable', 'string', 'max:255'],
            'show_title' => ['nullable', 'boolean'],
            'is_enabled' => ['nullable', 'boolean'],
            'show_date' => ['nullable', 'boolean'],
            'record_limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'collection_id' => ['nullable', 'integer', Rule::exists('collections', 'id')->where('site_id', Site::defaultId())],
            'view_id' => ['nullable', 'integer', 'exists:views,id'],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['integer', 'exists:categories,id'],
        ]);
        // A browser omits unchecked boxes and empty fields.
        $data += ['title' => null, 'record_limit' => null, 'collection_id' => null, 'view_id' => null, 'categories' => []];
        foreach (['show_title', 'is_enabled', 'show_date'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }

        return DB::transaction(function () use ($data, $module): Module {
            $module->fill(collect($data)->except('categories')->all() + ['updated_by' => Auth::id()] + ($module->exists ? [] : ['created_by' => Auth::id()]))->save();
            try {
                $module->syncCategories($data['categories']);
            } catch (\InvalidArgumentException) {
                throw ValidationException::withMessages(['categories' => 'فقط دسته‌های انتهایی (برگ) قابل انتخاب‌اند.']);
            }

            return $module;
        });
    }
}
