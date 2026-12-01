<?php

namespace App\Models;

use App\Models\Concerns\{Audited, TrashesAtomically, BelongsToSite};
use App\Modules\{ModuleRegistry, ModuleType};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, BelongsToMany, HasMany};

/**
 * A content block: a registry type + a record source (its chosen categories) + views (list, content, archive, print) +
 * settings. It lives independently of pages; ModulePlacement puts it into a part of a page.
 */
class Module extends Model
{
    use TrashesAtomically, Audited, BelongsToSite;

    protected $fillable = ['site_id', 'type_key', 'title', 'show_title', 'icons', 'is_enabled', 'show_date', 'record_limit', 'view_id', 'content_view_id', 'archive_view_id', 'print_view_id', 'archive_enabled', 'archive_mode', 'archive_per_page', 'settings', 'created_by', 'updated_by'];

    /** Same defaults as the table, so a model that was just created behaves like one loaded from the database. */
    protected $attributes = ['show_title' => true, 'is_enabled' => true, 'show_date' => false, 'archive_enabled' => false, 'archive_mode' => 'paged', 'archive_per_page' => 20];

    protected function casts(): array
    {
        return ['show_title' => 'boolean', 'is_enabled' => 'boolean', 'show_date' => 'boolean', 'archive_enabled' => 'boolean', 'icons' => 'array', 'settings' => 'array'];
    }

    public function type(): ModuleType
    {
        return ModuleRegistry::get($this->type_key);
    }

    /** Records shown = those in ANY of these categories; none selected = no records. */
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

    public function contentView(): BelongsTo
    {
        return $this->belongsTo(ModuleView::class, 'content_view_id');
    }

    public function archiveView(): BelongsTo
    {
        return $this->belongsTo(ModuleView::class, 'archive_view_id');
    }

    public function printView(): BelongsTo
    {
        return $this->belongsTo(ModuleView::class, 'print_view_id');
    }

    public function placements(): HasMany
    {
        return $this->hasMany(ModulePlacement::class);
    }
}
