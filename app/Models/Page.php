<?php

namespace App\Models;

use App\Enums\Status;
use App\Models\Concerns\{Audited, BelongsToSite, IsTree, Revisable, SanitizesContent, Taxonomy, Translatable};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A page: panel tree node (parent/position), one language, one template, translation group member, revisable. */
class Page extends Model
{
    use Audited, BelongsToSite, IsTree, Revisable, SanitizesContent, Taxonomy, Translatable;

    protected $fillable = ['site_id', 'parent_id', 'position', 'language', 'template_id', 'title', 'name', 'slug', 'content', 'status', 'publish_at', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['status' => Status::class, 'publish_at' => 'datetime'];
    }

    protected function treeScope(): array
    {
        return ['site_id'];
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position')->orderBy('id');
    }
}
