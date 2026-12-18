<?php

namespace App\Http\Controllers\Admin;

use App\Admin\CategoryOptions;
use App\Http\Controllers\Controller;
use App\Admin\Siblings;
use App\Models\{Category, Locale, Site};
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Validation\{Rule, ValidationException};
use Illuminate\View\View;

/**
 * Categories: the site's one tree. Only leaves can be given to content or chosen by a module; any record and any
 * module may use any leaf. A category in use (content or module filters) cannot be deleted.
 * Permission categories.manage.  Renders: resources/views/admin/categories/{index,form}.blade.php.
 */
class CategoryAdminController extends Controller
{
    public function index(): View
    {
        return view('admin.categories.index', ['byParent' => Category::query()->orderBy('position')->orderBy('id')->get()->groupBy(fn (Category $c) => $c->parent_id ?? 0)]);
    }

    /** ?parent=<id> (the tree's "new sub-category") pre-selects the parent. */
    public function create(Request $request): View
    {
        return $this->form(new Category(['language' => Site::query()->whereKey(Site::defaultId())->value('default_language'), 'parent_id' => $request->integer('parent') ?: null]));
    }

    public function store(Request $request): RedirectResponse
    {
        $category = $this->save($request, new Category);

        // the form opens empty again for the next one (same parent and language), with a short link to edit this one
        if ($request->boolean('embed')) { // inside the quick-create popup: go to the edit form, which tells the opener the id
            return redirect()->route('admin.categories.edit', $category)->with('status', 'دسته ساخته شد.');
        }

        return redirect()->route('admin.categories.create', ['parent' => $category->parent_id])->with('status', 'دسته «'.$category->title.'» ساخته شد.')->with('created', route('admin.categories.edit', $category));
    }

    public function edit(Category $category): View
    {
        return $this->form($category);
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $this->save($request, $category);

        return back()->with('status', 'ذخیره شد.');
    }

    /** One-click copy of this category (not its sub-categories or items), next to the original. */
    public function duplicate(Category $category): RedirectResponse
    {
        $copy = DB::transaction(function () use ($category): Category {
            $copy = Category::create(['language' => $category->language, 'name' => $category->name.' (کپی)', 'title' => $category->title.' (کپی)']);
            $copy->moveTo($category->parent_id ? Category::find($category->parent_id) : null, 'inside');

            return $copy;
        });

        return redirect()->route('admin.categories.edit', $copy)->with('status', 'کپی ساخته شد.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        $children = $category->children()->pluck('title');
        $uses = DB::table('categorizables')->where('category_id', $category->id)->count() + DB::table('module_categories')->where('category_id', $category->id)->count();
        if ($children->isNotEmpty() || $uses > 0) {
            return back()->withErrors(['delete' => 'حذف نمی‌شود: '.($children->isNotEmpty() ? 'زیردسته دارد ('.$children->implode('، ').'). ' : '').($uses > 0 ? "به {$uses} مورد (صفحه، رکورد یا ماژول) وصل است." : '')]);
        }
        $category->delete();

        return redirect()->route('admin.categories')->with('status', 'دسته به زباله‌دان رفت و تا '.config('cms.trash_days').' روز قابل بازگردانی است.');
    }

    private function form(Category $category): View
    {
        return view('admin.categories.form', [
            'category' => $category,
            'locales' => Locale::query()->where('site_id', Site::defaultId())->orderBy('code')->get(['code', 'name']),
            'parents' => CategoryOptions::all($category->id),
            'siblings' => Siblings::categories(),
        ]);
    }

    private function save(Request $request, Category $category): Category
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'language' => ['required', Rule::exists('locales', 'code')->where('site_id', Site::defaultId())],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);
        $data += ['parent_id' => null];
        $data['title'] = $data['name']; // the title is not asked: it follows the name

        return DB::transaction(function () use ($data, $category): Category {
            $isNew = ! $category->exists;
            $parent = $data['parent_id'] ? Category::findOrFail($data['parent_id']) : null;
            $category->fill(collect($data)->except('parent_id')->all());
            $category->save();
            if ($isNew || $category->parent_id !== $parent?->id) {
                try {
                    $category->moveTo($parent, 'inside');
                } catch (\InvalidArgumentException) {
                    throw ValidationException::withMessages(['parent_id' => 'این دسته را نمی‌توان زیر خودش یا زیرمجموعه‌اش گذاشت.']);
                }
            }

            return $category;
        });
    }
}
