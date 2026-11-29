<?php

namespace App\Admin;

use App\Models\Category;
use App\Rendering\ModuleData;

/**
 * The choices of a category picker: LEAF categories only (branches and roots just organise the tree),
 * each labelled with its whole path ("A / B / C"). With a collection id: that collection's categories
 * and the shared ones; without: every category.
 *
 * Used by: PageAdminController, RecordAdminController (feeding components/admin/picker).
 */
final class CategoryOptions
{
    /** @return list<array{id: int, label: string}> */
    public static function leaves(?int $collectionId = null): array
    {
        $tree = Category::query()->orderBy('position')->orderBy('id')->get()->keyBy('id');
        $branches = $tree->pluck('parent_id')->filter()->unique()->all();

        return $tree->reject(fn (Category $c) => in_array($c->id, $branches, true))
            ->filter(fn (Category $c) => $collectionId === null || $c->collection_id === null || $c->collection_id === $collectionId)
            ->map(fn (Category $c) => ['id' => $c->id, 'label' => ModuleData::category($c, $tree)['path']])
            ->sortBy('label')->values()->all();
    }
}
