<?php

namespace App\Services;

use App\Models\{Module, ModulePlacement, Page, Template};
use App\Modules\ModuleRegistry;
use App\Support\TemplateLayout;
use Illuminate\Support\Facades\{Auth, DB};

/**
 * Creates the modules a template's page-builder layout lists ("modules": [...] of a column) on one page,
 * each with the type's default settings, placed in that column's part.
 *
 * Modes: `rebuild` = the page's modules in those parts are removed (a module that sits nowhere else goes to the
 * trash) and made again; `keep` = existing ones stay, only the missing ones are added; `none` = nothing.
 *
 * Called by: Admin\TemplateAdminController (saving a template), Admin\PageAdminController and PageLayoutController
 * (a page gets a template: mode keep).
 */
final class TemplateModules
{
    public function __construct(private readonly ModuleScaffold $scaffold) {}

    public function apply(Template $template, Page $page, string $mode): void
    {
        $spec = TemplateLayout::modules($template->layout ?? []);
        if ($mode === 'none' || $spec === []) {
            return;
        }
        DB::transaction(function () use ($spec, $page, $mode): void {
            foreach ($spec as $part => $types) {
                $placed = ModulePlacement::with('module')->where(['page_id' => $page->id, 'part_key' => $part])->get();
                $existing = [];
                if ($mode === 'rebuild') {
                    ModulePlacement::whereIn('id', $placed->pluck('id'))->delete();
                    Module::whereIn('id', $placed->pluck('module_id'))->whereDoesntHave('placements')->get()->each->delete();
                } else {
                    $existing = $placed->pluck('module.type_key')->all();
                }
                foreach ($types as $type) {
                    if (($i = array_search($type, $existing, true)) !== false) {
                        unset($existing[$i]); // this one is already there

                        continue;
                    }
                    $this->add($page, $part, $type);
                }
            }
        });
    }

    private function add(Page $page, string $part, string $typeKey): void
    {
        $type = ModuleRegistry::get($typeKey);
        $module = Module::create(['type_key' => $type->key, 'title' => $type->label.' — '.($page->title ?: $page->name).' / '.$part, 'record_limit' => $type->defaultLimit, 'created_by' => Auth::id(), 'updated_by' => Auth::id()]);
        $this->scaffold->apply($module, $page);
        ModulePlacement::create(['page_id' => $page->id, 'part_key' => $part, 'module_id' => $module->id, 'position' => (int) ModulePlacement::where(['page_id' => $page->id, 'part_key' => $part])->max('position') + 1]);
    }
}
