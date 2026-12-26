<?php

namespace App\Admin;

use App\Models\{Module, ModulePlacement, Page};
use Illuminate\Support\Collection;

/**
 * What the layout screen shows for one page: the template's parts IN THE ORDER THEY APPEAR in the template,
 * each with its modules in render order, plus the "hidden" placements whose part the template no longer has.
 * Disabled modules stay in their part but are flagged (the screen shows them differently).
 *
 * Used by: App\Http\Controllers\Admin\PageLayoutController::show().  Shown by: admin/pages/layout.blade.php.
 */
final class PageLayout
{
    /**
     * @return array{parts: array<string, list<array<string, mixed>>>, hidden: list<array<string, mixed>>, partKeys: list<string>}
     */
    public static function build(Page $page): array
    {
        $partKeys = $page->template?->parts ?? [];
        $parts = array_fill_keys($partKeys, []);
        $hidden = [];

        $placements = $page->placements()->with('module.categories', 'module.view')->get();
        $viewUsers = Module::query()->whereIn('view_id', $placements->pluck('module.view_id')->filter()->unique())->groupBy('view_id')->selectRaw('view_id, count(*) as users')->pluck('users', 'view_id');
        $sharedWith = self::sharedWith($page, $placements->pluck('module_id')->all());

        foreach ($placements as $placement) {
            if ($placement->module === null) {
                continue; // the module is in the trash; its placement stays and comes back with it
            }
            $item = self::item($placement, $sharedWith[$placement->module_id] ?? [], $viewUsers);
            in_array($placement->part_key, $partKeys, true) ? $parts[$placement->part_key][] = $item : $hidden[] = $item;
        }

        return ['parts' => $parts, 'hidden' => $hidden, 'partKeys' => $partKeys];
    }

    /**
     * The other pages that show each of these modules (one query): a module placed on several pages is ONE shared module,
     * so a change made here shows there too.
     *
     * @return array<int, list<array{id: int, title: string}>> module id => pages
     */
    private static function sharedWith(Page $page, array $moduleIds): array
    {
        return ModulePlacement::query()->whereIn('module_id', $moduleIds)->where('page_id', '!=', $page->id)->with('page:id,title,name')->get()
            ->filter(fn ($p) => $p->page !== null) // a page in the trash is not listed
            ->groupBy('module_id')
            ->map(fn ($group) => $group->unique('page_id')->map(fn ($p) => ['id' => $p->page->id, 'title' => $p->page->title ?: $p->page->name])->values()->all())
            ->all();
    }

    /** @return array<string, mixed> */
    private static function item(ModulePlacement $p, array $sharedWith, Collection $viewUsers): array
    {
        $m = $p->module;

        return [
            'id' => $p->id,
            'part_key' => $p->part_key,
            'module_id' => $m->id,
            'shared_with' => $sharedWith,
            'title' => $m->title,
            'type' => $m->type()->label,
            'type_key' => $m->type_key,
            'icon' => $m->type()->icon,
            'enabled' => $m->is_enabled,
            'show_title' => $m->show_title,
            'show_date' => $m->show_date,
            'record_limit' => $m->record_limit,
            'attachments' => ($m->settings['attachments'] ?? true) !== false,
            'view_id' => $m->view_id,
            'view' => $m->view ? ['html' => $m->view->html, 'css' => $m->view->css, 'js' => $m->view->js, 'preset' => $m->view->is_preset, 'users' => (int) ($viewUsers[$m->view_id] ?? 1)] : null, // the code edited in the gear popup
            'category_ids' => $m->categories->pluck('id')->all(),
            'icons' => collect($m->icons ?? [])->map(fn ($i) => ($i['icon'] ?? '').(($i['enabled'] ?? true) ? '' : '|off'))->implode("\n"),
            'shortcode' => '[{MODULE_'.$m->id.'}]', // paste into any content to show this module there
        ];
    }
}
