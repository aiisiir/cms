<?php

namespace App\Models;

use App\Enums\Status;
use App\Models\Concerns\{Audited, TrashesAtomically, BelongsToSite, IsTree, Revisable, SanitizesContent, Taxonomy, Translatable};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** A page: panel tree node (parent/position), one language, one template, translation group member, revisable. */
class Page extends Model
{
    use TrashesAtomically, Audited, BelongsToSite, IsTree, Revisable, SanitizesContent, Taxonomy, Translatable;

    protected $fillable = ['site_id', 'parent_id', 'position', 'language', 'template_id', 'title', 'name', 'slug', 'is_home', 'content', 'head_items', 'fonts', 'status', 'publish_at', 'created_by', 'updated_by'];

    /** Same defaults as the table, so a model that was just created behaves like one loaded from the database. */
    protected $attributes = ['status' => 'draft', 'position' => 0];

    protected function casts(): array
    {
        return ['status' => Status::class, 'publish_at' => 'datetime', 'head_items' => 'array', 'fonts' => 'array'];
    }

    protected static function booted(): void
    {
        // Moving to the trash must not strand sub-pages or leave the language without its home page.
        static::deleting(function (self $p): void {
            if (! $p->isForceDeleting() && ($p->is_home || static::query()->where('parent_id', $p->id)->exists())) {
                throw new \DomainException('A home page or a page with sub-pages cannot be deleted.');
            }
        });
    }

    /** NULL in the database means "not home": always a real boolean here. */
    protected function getIsHomeAttribute(?int $value): bool
    {
        return (bool) $value;
    }

    /** Stored as 1 or NULL (never 0), see the pages migration. */
    protected function setIsHomeAttribute(?bool $value): void
    {
        $this->attributes['is_home'] = $value ? 1 : null;
    }

    /** Makes this page the home page of its language; the previous one stops being home, atomically. */
    public function makeHome(): void
    {
        DB::transaction(function (): void {
            static::query()->where(['site_id' => $this->site_id, 'language' => $this->language])->lockForUpdate()->update(['is_home' => null]);
            static::query()->whereKey($this->id)->update(['is_home' => 1]);
        });
        $this->refresh();
    }

    protected function treeScope(): array
    {
        return ['site_id'];
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position')->orderBy('id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    /** Modules placed on this page, in render order (part by part, then position). */
    public function placements(): HasMany
    {
        return $this->hasMany(ModulePlacement::class)->orderBy('part_key')->orderBy('position')->orderBy('id');
    }

    /**
     * Placements whose part no longer exists in the page's template (or all of them when the page has
     * no template). They are NOT rendered, but nothing is deleted: the panel lists them as hidden
     * parts/modules so the admin can move them into the template, keep them, or delete them.
     *
     * @return EloquentCollection<int, ModulePlacement>
     */
    public function hiddenPlacements(): EloquentCollection
    {
        $parts = $this->template?->parts ?? [];

        return $this->placements()->with('module')->get()->reject(fn (ModulePlacement $p) => in_array($p->part_key, $parts, true))->values();
    }

    /** Every page in tree order as [Page, depth] (a parent before its children): the sidebar tree and the page choosers use it. */
    public static function flatTree(): array
    {
        $by = static::query()->orderBy('position')->orderBy('id')->get()->groupBy(fn (self $p) => $p->parent_id ?? 0);
        $walk = function (int $parent, int $depth) use (&$walk, $by): array {
            $rows = [];
            foreach ($by->get($parent, []) as $page) {
                $rows[] = [$page, $depth];
                $depth < 20 && array_push($rows, ...$walk($page->id, $depth + 1));
            }

            return $rows;
        };

        return $walk(0, 0);
    }
}
