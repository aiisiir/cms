<?php

namespace App\Services;

use App\Models\{Category, Module, ModuleView, Page, Site};
use App\Modules\ModuleRegistry;
use App\Rendering\ModuleInspector;
use Illuminate\Support\Facades\Auth;

/**
 * Gives a NEW module what it needs to work right away: a view and its own category.
 *  - The view is ONE shared default per module type («نمای پیش‌فرض – اخبار», made the first time and reused), so ten modules do not
 *    mean ten views. It is the "parameters view" (a small box with the module's data as JSON), so the author sees the real variable
 *    names; edit it from a module's gear popup (it changes every module sharing it), or tick «نمای اختصاصی» there to give that module its own copy.
 *  - The category is "<page> - <module>": a leaf under a root named like the page; it becomes the module's category filter, so a record
 *    opened from the module's "+" button lands in it and shows in that module (without a page: just the module's name, top level).
 * What the creator already chose (a view, categories) is left alone.
 *
 * Called by: PageLayoutController::store, TemplateModules::add, ModuleAdminController::store.
 */
final class ModuleScaffold
{

    public function apply(Module $module, ?Page $page = null): void
    {
        $label = ($page ? ($page->title ?: $page->name).' - ' : '').($module->title ?: ModuleRegistry::get($module->type_key)->label);

        if ($module->view_id === null) {
            $module->update(['view_id' => $this->defaultView($module->type_key)->id]);
        }

        if (! $module->categories()->exists()) {
            $language = $page?->language ?? Site::query()->whereKey(Site::defaultId())->value('default_language');
            $leaf = Category::create(['language' => $language, 'title' => mb_substr($label, 0, 255), 'name' => mb_substr($label, 0, 100)]);
            $leaf->moveTo($page ? $this->root($page, $language) : null, 'inside');
            $module->syncCategories([$leaf->id]);
        }
    }

    /** The shared default view of a module type: made once, then reused by every new module of that type. */
    public function defaultView(string $type): ModuleView
    {
        $trashed = ModuleView::onlyTrashed()->where(['name' => 'default-'.$type, 'module_type' => $type])->first();
        $trashed?->restore(); // a default view that went to the trash comes back rather than being made twice

        return ModuleView::query()->firstOrCreate(['name' => 'default-'.$type, 'module_type' => $type], [
            'site_id' => Site::defaultId(), 'title' => 'نمای پیش‌فرض – '.ModuleRegistry::get($type)->label, 'html' => ModuleInspector::HTML, 'css' => ModuleInspector::CSS, 'js' => null,
            'created_by' => Auth::id(), 'updated_by' => Auth::id(),
        ]);
    }

    /** A private copy of the module's view (named "<page> - <module>") for the module that wants to differ from the others. */
    public function ownView(Module $module, ?Page $page, ?string $title = null): ModuleView
    {
        $label = ($page ? ($page->title ?: $page->name).' - ' : '').($module->title ?: ModuleRegistry::get($module->type_key)->label);
        $copy = $module->view->replicate(['is_preset', 'created_at', 'updated_at', 'deleted_at'])->fill(['title' => mb_substr(filled($title) ? $title : $label, 0, 255), 'name' => 'module-'.$module->id, 'is_preset' => false, 'created_by' => Auth::id(), 'updated_by' => Auth::id()]);
        $copy->save();
        $module->update(['view_id' => $copy->id]);

        return $copy;
    }

    /** The top-level category named like the page (made once, reused by the page's other modules). */
    private function root(Page $page, string $language): Category
    {
        $name = mb_substr($page->title ?: $page->name, 0, 100);

        return Category::query()->whereNull('parent_id')->where(['language' => $language, 'name' => $name])->first()
            ?? tap(Category::create(['language' => $language, 'title' => mb_substr($name, 0, 255), 'name' => $name]), fn (Category $c) => $c->moveTo(null, 'inside'));
    }
}
