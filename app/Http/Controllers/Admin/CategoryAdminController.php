<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{Category, Collection, Locale, Site};
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Validation\{Rule, ValidationException};
use Illuminate\View\View;

/**
 * Categories: a tree, shared by all collections or scoped to one. Only leaves can be given to content
 * or chosen by a module. A category in use (content or module filters) cannot be deleted.
 * Permission categories.manage.  Renders: resources/views/admin/categories/{index,form}.blade.php.
 */
class CategoryAdminController extends Controller
{
    public function index(): View
    {
        $byParent = Category::query()->orderBy('position')->orderBy('id')->get()->groupBy(fn (Category $c) => $c->parent_id ?? 0);

        return view('admin.categories.index', ['rows' => $this->flatten($byParent, 0, 0), 'collections' => Collection::pluck('title', 'id')]);
    }

    public function create(): View
    {
        return $this->form(new Category(['language' => Site::query()->whereKey(Site::defaultId())->value('default_language')]));
    }

    public function store(Request $request): RedirectResponse
    {
        return redirect()->route('admin.categories.edit', $this->save($request, new Category))->with('status', 'دسته ساخته شد.');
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

    public function destroy(Category $category): RedirectResponse
    {
        $children = $category->children()->pluck('title');
        $uses = DB::table('categorizables')->where('category_id', $category->id)->count() + DB::table('module_categories')->where('category_id', $category->id)->count();
        if ($children->isNotEmpty() || $uses > 0) {
            return back()->withErrors(['delete' => 'حذف نمی‌شود: '.($children->isNotEmpty() ? 'زیردسته دارد ('.$children->implode('، ').'). ' : '').($uses > 0 ? "به {$uses} مورد (صفحه، رکورد یا ماژول) وصل است." : '')]);
        }
        $category->delete();

        return redirect()->route('admin.categories')->with('status', 'دسته حذف شد.');
    }

    private function form(Category $category): View
    {
        return view('admin.categories.form', [
            'category' => $category,
            'collections' => Collection::query()->orderBy('title')->get(['id', 'title']),
            'locales' => Locale::query()->where('site_id', Site::defaultId())->orderBy('code')->get(['code', 'name']),
            'parents' => Category::query()->where('id', '!=', $category->id ?? 0)->orderBy('title')->get(['id', 'title', 'collection_id']),
        ]);
    }

    private function save(Request $request, Category $category): Category
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:100'],
            'language' => ['required', Rule::exists('locales', 'code')->where('site_id', Site::defaultId())],
            'collection_id' => ['nullable', 'integer', 'exists:collections,id'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);
        $data += ['collection_id' => null, 'parent_id' => null];

        return DB::transaction(function () use ($data, $category): Category {
            $isNew = ! $category->exists;
            $parent = $data['parent_id'] ? Category::findOrFail($data['parent_id']) : null;
            // A child lives in its parent's scope: same collection (or shared) as the parent.
            $data['collection_id'] = $parent ? $parent->collection_id : $data['collection_id'];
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

    private function flatten($byParent, int $parent, int $depth): array
    {
        $rows = [];
        foreach ($byParent->get($parent, []) as $category) {
            $rows[] = [$category, $depth];
            $depth < 20 && array_push($rows, ...$this->flatten($byParent, $category->id, $depth + 1));
        }

        return $rows;
    }
}
