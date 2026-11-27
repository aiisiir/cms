<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Adjacency-list tree (`parent_id` + `position`) used by the panel only; public URLs stay flat.
 *
 * Invariants kept by moveTo(): no cycles, siblings are numbered 0..n-1 without gaps, a node never
 * leaves its tree (the columns in treeScope(), e.g. the site). The whole move runs in one
 * transaction that locks the rows it reads (SELECT ... FOR UPDATE), so two concurrent moves cannot
 * combine into a cycle even though each looked valid on its own.
 */
trait IsTree
{
    /** Columns that fence one tree from another (e.g. ['site_id'] or ['site_id', 'collection_id']). */
    abstract protected function treeScope(): array;

    /**
     * Moves this node relative to $target.
     *
     * @param  string  $mode  inside (last child of target) | before | after (sibling of target).
     *                        A null target with "inside" moves the node to the root.
     */
    public function moveTo(?self $target, string $mode): void
    {
        if (! in_array($mode, ['inside', 'before', 'after'], true)) {
            throw new InvalidArgumentException("Unknown move mode: {$mode}");
        }
        if ($target === null && $mode !== 'inside') {
            throw new InvalidArgumentException('Moving before/after needs a target.');
        }

        DB::transaction(function () use ($target, $mode): void {
            // In-memory copies may be stale; judge the locked database state only.
            $self = static::query()->lockForUpdate()->findOrFail($this->getKey());
            $target = $target === null ? null : static::query()->lockForUpdate()->findOrFail($target->getKey());

            if ($target !== null) {
                $self->assertCanMoveUnder($target);
            }

            $parentId = $target === null ? null : ($mode === 'inside' ? $target->getKey() : $target->parent_id);
            $ids = $self->siblings($parentId)->whereKeyNot($self->getKey())->orderBy('position')->orderBy('id')->lockForUpdate()->pluck('id')->all();

            $at = count($ids);
            if ($target !== null && $mode !== 'inside') {
                $found = array_search($target->getKey(), $ids, true);
                $found === false && throw new InvalidArgumentException('Target is not among its own siblings.');
                $at = $found + ($mode === 'after' ? 1 : 0);
            }
            array_splice($ids, $at, 0, [$self->getKey()]);

            // Plain query updates (no model events): a move is not a content change.
            foreach ($ids as $position => $id) {
                static::query()->whereKey($id)->update($id === $self->getKey() ? ['position' => $position, 'parent_id' => $parentId] : ['position' => $position]);
            }
        });

        $this->refresh();
    }

    /** Refuses moves into itself, into its own subtree, or into another tree. */
    private function assertCanMoveUnder(self $target): void
    {
        foreach ($this->treeScope() as $column) {
            if ($target->{$column} !== $this->{$column}) {
                throw new InvalidArgumentException('Target belongs to another tree.');
            }
        }
        if ($target->getKey() === $this->getKey() || in_array($this->getKey(), $target->ancestorIds(), true)) {
            throw new InvalidArgumentException('A node cannot move into itself or its own descendants.');
        }
    }

    /** @return list<int> ancestors of this node, nearest first, each read FOR UPDATE */
    private function ancestorIds(): array
    {
        $ids = [];
        for ($id = $this->parent_id; $id !== null; $id = static::query()->lockForUpdate()->whereKey($id)->value('parent_id')) {
            if (in_array($id, $ids, true)) {
                break; // already-corrupt data: stop instead of looping forever
            }
            $ids[] = $id;
        }

        return $ids;
    }

    private function siblings(?int $parentId): Builder
    {
        $query = static::query();
        foreach ($this->treeScope() as $column) {
            $this->{$column} === null ? $query->whereNull($column) : $query->where($column, $this->{$column});
        }

        return $parentId === null ? $query->whereNull('parent_id') : $query->where('parent_id', $parentId);
    }
}
