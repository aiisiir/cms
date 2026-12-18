<?php

namespace App\Models;

use App\Models\Concerns\{Audited, BelongsToSite, IsTree, TrashesAtomically};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Node of the site's one category tree; attach leaves with Taxonomy::categories(). Any record or module may use any category. */
class Category extends Model
{
    use Audited, BelongsToSite, IsTree, TrashesAtomically;

    protected $fillable = ['site_id', 'parent_id', 'position', 'language', 'title', 'name'];

    protected function treeScope(): array
    {
        return ['site_id'];
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position')->orderBy('id');
    }

    /** Only leaves may be assigned to content or chosen by a module; branches and roots just organise the tree. */
    public static function assertLeaves(array $ids): void
    {
        $branch = static::query()->whereIn('id', $ids)->whereHas('children')->value('title');
        if ($branch !== null) {
            throw new \InvalidArgumentException("Category \"{$branch}\" has sub-categories; choose a leaf.");
        }
    }
}
