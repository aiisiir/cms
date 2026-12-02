<?php

namespace App\Admin;

use App\Models\{ModulePlacement, Page};

/**
 * What the layout screen shows for one layout (variant) of a page: the template's parts IN THE ORDER THEY APPEAR in the template,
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
    public static function build(Page $page, string $variant = 'home'): array
    {
        $partKeys = $page->templateFor($variant)?->parts ?? [];
        $parts = array_fill_keys($partKeys, []);
        $hidden = [];

        foreach ($page->placements()->where('variant', $variant)->with('module')->get() as $placement) {
            if ($placement->module === null) {
                continue; // the module is in the trash; its placement stays and comes back with it
            }
            $item = self::item($placement);
            in_array($placement->part_key, $partKeys, true) ? $parts[$placement->part_key][] = $item : $hidden[] = $item;
        }

        return ['parts' => $parts, 'hidden' => $hidden, 'partKeys' => $partKeys];
    }

    /** @return array<string, mixed> */
    private static function item(ModulePlacement $p): array
    {
        $m = $p->module;

        return [
            'id' => $p->id,
            'part_key' => $p->part_key,
            'module_id' => $m->id,
            'title' => $m->title,
            'type' => $m->type()->label,
            'enabled' => $m->is_enabled,
            'shortcode' => '[{MODULE_'.$m->id.'}]', // paste into any content to show this module there
        ];
    }
}
