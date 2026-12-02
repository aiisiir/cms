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

    protected $fillable = ['site_id', 'parent_id', 'position', 'language', 'template_id', 'content_template_id', 'archive_template_id', 'title', 'name', 'slug', 'is_home', 'content', 'head_items', 'status', 'publish_at', 'created_by', 'updated_by'];

    /** Same defaults as the table, so a model that was just created behaves like one loaded from the database. */
    protected $attributes = ['status' => 'draft', 'position' => 0];

    protected function casts(): array
    {
        return ['status' => Status::class, 'publish_at' => 'datetime', 'head_items' => 'array'];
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

    /** Layouts a page has: its own (home) and one each for the content and archive pages of its modules. */
    public const VARIANTS = ['home', 'content', 'archive'];

    public function contentTemplate(): BelongsTo
    {
        return $this->belongsTo(Template::class, 'content_template_id');
    }

    public function archiveTemplate(): BelongsTo
    {
        return $this->belongsTo(Template::class, 'archive_template_id');
    }

    /** Content/archive layouts are independent once the page has a template of its own for them; until then they ARE the home layout. */
    public function isIndependent(string $variant): bool
    {
        return $variant === 'home' || $this->{$variant.'_template_id'} !== null;
    }

    /** The template that frames the page of this variant (null = the raw layout). */
    public function templateFor(string $variant): ?Template
    {
        return match (true) {
            $variant === 'content' && $this->content_template_id !== null => $this->contentTemplate,
            $variant === 'archive' && $this->archive_template_id !== null => $this->archiveTemplate,
            default => $this->template,
        };
    }

    /** The placements that fill the layout of this variant: its own when independent, else the home ones. */
    public function placementsFor(string $variant): HasMany
    {
        return $this->placements()->where('variant', $this->isIndependent($variant) ? $variant : 'home');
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
        return $this->placements()->with('module')->get()->reject(fn (ModulePlacement $p) => in_array($p->part_key, $this->templateFor($p->variant)?->parts ?? [], true))->values();
    }
}
