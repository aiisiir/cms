<?php

namespace App\Http\Controllers\Admin;

use App\Auth\Permission;
use App\Http\Controllers\Controller;
use App\Models\{Category, MediaAsset, Module, ModuleView, Page, Record, Template};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * The trash: pages, records and modules that were deleted, restorable until cms.trash_days have passed
 * (then `cms:purge-trash` removes them and their history). Each type is listed only for users who may manage it.
 * Renders: resources/views/admin/trash/index.blade.php.
 */
class TrashController extends Controller
{
    /** @var array<string, array{0: class-string<Model>, 1: Permission, 2: string}> type => [model, permission, label] */
    private const TYPES = [
        'page' => [Page::class, Permission::Pages, 'صفحه‌ها'],
        'record' => [Record::class, Permission::Records, 'رکوردها'],
        'media' => [MediaAsset::class, Permission::Media, 'رسانه‌ها'],
        'module' => [Module::class, Permission::Modules, 'ماژول‌ها'],
        'template' => [Template::class, Permission::Templates, 'قالب‌ها'],
        'view' => [ModuleView::class, Permission::Views, 'نماها'],
        'category' => [Category::class, Permission::Categories, 'دسته‌بندی‌ها'],
    ];

    public function index(): View
    {
        $groups = [];
        foreach (self::TYPES as $type => [$model, $permission, $label]) {
            if (! auth()->user()->hasPermission($permission)) {
                continue;
            }
            $groups[$type] = ['label' => $label, 'items' => $model::onlyTrashed()->orderByDesc('deleted_at')->limit(200)->get()];
        }

        return view('admin.trash.index', ['groups' => $groups, 'days' => config('cms.trash_days')]);
    }

    public function restore(string $type, int $id): RedirectResponse
    {
        $item = $this->find($type, $id);
        $item->restore();
        // A page or category whose parent is still in the trash comes back at the top level (it would be invisible otherwise).
        if (($item instanceof Page || $item instanceof Category) && $item->parent_id !== null && $item::withTrashed()->whereKey($item->parent_id)->whereNotNull('deleted_at')->exists()) {
            $item->moveTo(null, 'inside');
        }

        return back()->with('status', 'بازگردانده شد.');
    }

    /** Permanent delete right now (with history). */
    public function purge(string $type, int $id): RedirectResponse
    {
        try {
            $this->find($type, $id)->forceDelete();
        } catch (\Illuminate\Database\QueryException) {
            return back()->withErrors(['purge' => 'حذف نهایی نشد: مورد دیگری هنوز به آن وابسته است (مثلاً زیرصفحه‌ای که در زباله‌دان است).']);
        }

        return back()->with('status', 'برای همیشه حذف شد.');
    }

    private function find(string $type, int $id): Model
    {
        [$model, $permission] = self::TYPES[$type] ?? abort(404);
        abort_unless(auth()->user()->hasPermission($permission), 403);

        return $model::onlyTrashed()->findOrFail($id);
    }
}
