<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Adjacency-list tree (parent_id + position) used only by the panel; public URLs stay flat. */
trait IsTree
{
    /** Columns that fence one tree from another (e.g. the site). */
    abstract protected function treeScope(): array;

    public function isDescendantOf(self $ancestor): bool
    {
        $id = $this->parent_id;
        while ($id) {
            if ($id === $ancestor->id) {
                return true;
            }
            $id = static::query()->whereKey($id)->value('parent_id');
        }

        return false;
    }

    /** $mode: inside | before | after. A null target with "inside" means the tree root. */
    public function moveTo(?self $target, string $mode): void
    {
        if (! in_array($mode, ['inside', 'before', 'after'], true)) {
            throw new InvalidArgumentException("Unknown move mode: {$mode}");
        }
        if ($target === null && $mode !== 'inside') {
            throw new InvalidArgumentException('Moving before/after needs a target.');
        }
        if ($target !== null) {
            if ($target->is($this) || $target->isDescendantOf($this)) {
                throw new InvalidArgumentException('A node cannot move into itself or its own descendants.');
            }
            foreach ($this->treeScope() as $column) {
                if ($target->{$column} !== $this->{$column}) {
                    throw new InvalidArgumentException('Target belongs to another tree.');
                }
            }
        }

        DB::transaction(function () use ($target, $mode): void {
            $parentId = $target === null ? null : ($mode === 'inside' ? $target->id : $target->parent_id);
            $ids = $this->siblings($parentId)->where('id', '!=', $this->id)->orderBy('position')->orderBy('id')->pluck('id')->all();

            $at = count($ids);
            if ($target !== null && $mode !== 'inside') {
                $found = array_search($target->id, $ids, true);
                if ($found === false) {
                    throw new InvalidArgumentException('Target is not in its own parent.');
                }
                $at = $found + ($mode === 'after' ? 1 : 0);
            }
            array_splice($ids, $at, 0, [$this->id]);

            foreach ($ids as $i => $id) {
                static::query()->whereKey($id)->update($id === $this->id ? ['position' => $i, 'parent_id' => $parentId] : ['position' => $i]);
            }
        });
        $this->refresh();
    }

    private function siblings(?int $parentId): Builder
    {
        $q = static::query();
        foreach ($this->treeScope() as $column) {
            $this->{$column} === null ? $q->whereNull($column) : $q->where($column, $this->{$column});
        }

        return $parentId === null ? $q->whereNull('parent_id') : $q->where('parent_id', $parentId);
    }
}
