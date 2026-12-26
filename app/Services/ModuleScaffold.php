<?php

namespace App\Services;

use App\Models\{Category, Module, ModuleView, Page, Site};
use App\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Auth;

/**
 * Gives a NEW module what it needs to work right away: its own view and its own category, both named "<page> - <module>"
 * (for example «صفحه اصلی - اخبار»; without a page just the module's name).
 *  - The view starts as the "parameters view" (the module's data printed as JSON), so the author sees the real variable names
 *    and edits the Mustache, CSS and JS from the module's gear popup.
 *  - The category is a leaf under a root named like the page; it becomes the module's category filter, so a record
 *    opened from the module's "+" button lands in it and shows in that module.
 * What the creator already chose (a view, categories) is left alone.
 *
 * Called by: PageLayoutController::store, TemplateModules::add, ModuleAdminController::store.
 */
final class ModuleScaffold
{
    /** Starting code of the view: the module's data as escaped JSON text. Its css keeps the box small. */
    public const HTML = '<section class="cms-inspect"><pre>{{json}}</pre></section>';

    public function apply(Module $module, ?Page $page = null): void
    {
        $label = ($page ? ($page->title ?: $page->name).' - ' : '').($page ? ModuleRegistry::get($module->type_key)->label : ($module->title ?: ModuleRegistry::get($module->type_key)->label));

        if ($module->view_id === null) {
            $view = ModuleView::create([
                'title' => mb_substr($label, 0, 255), 'name' => 'module-'.$module->id, 'module_type' => $module->type_key,
                'html' => self::HTML, 'css' => \App\Rendering\ModuleInspector::CSS, 'js' => null,
                'created_by' => Auth::id(), 'updated_by' => Auth::id(),
            ]);
            $module->update(['view_id' => $view->id]);
        }

        if (! $module->categories()->exists()) {
            $language = $page?->language ?? Site::query()->whereKey(Site::defaultId())->value('default_language');
            $leaf = Category::create(['language' => $language, 'title' => mb_substr($label, 0, 255), 'name' => mb_substr($label, 0, 100)]);
            $leaf->moveTo($page ? $this->root($page, $language) : null, 'inside');
            $module->syncCategories([$leaf->id]);
        }
    }

    /** The top-level category named like the page (made once, reused by the page's other modules). */
    private function root(Page $page, string $language): Category
    {
        $name = mb_substr($page->title ?: $page->name, 0, 100);

        return Category::query()->whereNull('parent_id')->where(['language' => $language, 'name' => $name])->first()
            ?? tap(Category::create(['language' => $language, 'title' => mb_substr($name, 0, 255), 'name' => $name]), fn (Category $c) => $c->moveTo(null, 'inside'));
    }
}
