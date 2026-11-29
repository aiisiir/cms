<?php

namespace App\Models;

use App\Models\Concerns\{Audited, BelongsToSite};
use App\Modules\{ModuleRegistry, ModuleType};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, BelongsToMany, HasMany};

/**
 * A content block: a registry type + a record source (collection, optional category filter) + a view +
 * settings. It lives independently of pages; ModulePlacement puts it into a part of a page.
 */
class Module extends Model
{
    use SoftDeletes, Audited, BelongsToSite;

    protected $fillable = ['site_id', 'type_key', 'title', 'show_title', 'icons', 'is_enabled', 'show_date', 'record_limit', 'collection_id', 'view_id', 'settings', 'created_by', 'updated_by'];

    /** Same defaults as the table, so a model that was just created behaves like one loaded from the database. */
    protected $attributes = ['show_title' => true, 'is_enabled' => true, 'show_date' => false];

    protected function casts(): array
    {
        return ['show_title' => 'boolean', 'is_enabled' => 'boolean', 'show_date' => 'boolean', 'icons' => 'array', 'settings' => 'array'];
    }

    public function type(): ModuleType
    {
        return ModuleRegistry::get($this->type_key);
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class);
    }

    /** Records shown = those in ANY of these categories; none selected = all records of the collection. */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'module_categories');
    }

    /** Replaces the category filter; leaves only. */
    public function syncCategories(array $ids): void
    {
        Category::assertLeaves($ids);
        $this->categories()->sync($ids);
    }

    /** Null = the module prints with its type's default view. */
    public function view(): BelongsTo
    {
        return $this->belongsTo(ModuleView::class, 'view_id');
    }

    public function placements(): HasMany
    {
        return $this->hasMany(ModulePlacement::class);
    }
}
