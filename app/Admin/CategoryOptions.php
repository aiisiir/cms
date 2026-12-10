<?php

namespace App\Admin;

use App\Models\Category;
use App\Rendering\ModuleData;

/**
 * The choices of a category picker: LEAF categories only (branches and roots just organise the tree),
 * each labelled with its whole path ("A / B / C"). The tree is one for the whole site.
 *
 * Used by: PageAdminController, RecordAdminController (feeding components/admin/picker).
 */
final class CategoryOptions
{
    /** @return list<array{id: int, label: string}> */
    public static function leaves(): array
    {
        $tree = Category::query()->orderBy('position')->orderBy('id')->get()->keyBy('id');
        $branches = $tree->pluck('parent_id')->filter()->unique()->all();

        return $tree->reject(fn (Category $c) => in_array($c->id, $branches, true))
            ->map(fn (Category $c) => ['id' => $c->id, 'label' => ModuleData::category($c, $tree)['path']])
            ->sortBy('label')->values()->all();
    }

    /** @return list<array{id: int, label: string}> every category, branches too, with its whole path: for the "parent" select. */
    public static function all(?int $except = null): array
    {
        $tree = Category::query()->orderBy('position')->orderBy('id')->get()->keyBy('id');

        return $tree->reject(fn (Category $c) => $c->id === $except)
            ->map(fn (Category $c) => ['id' => $c->id, 'label' => ModuleData::category($c, $tree)['path']])
            ->sortBy('label')->values()->all();
    }
}
