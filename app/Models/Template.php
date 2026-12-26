<?php

namespace App\Models;

use App\Models\Concerns\{Audited, BelongsToSite, DuplicatesWithUniqueName, Revisable, TrashesAtomically};
use App\Services\ThemeFolders;
use App\Support\{TemplateLayout, TemplateParts};
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A page layout written by the super admin: markup with `[{PART_name}]` placeholders (either just the body
 * or, in mode `document`, the whole HTML page; in mode `json` the body is generated from `layout`, see App\Support\TemplateLayout), structured head items, and an internal stylesheet/script,
 * each switchable. Versioned (Revisable), so this row
 * is always the current version. `parts` is derived from `html` on every save and is what the
 * "hidden parts and modules" check compares placements against.
 *
 * Printed by: App\Rendering\PageRenderer.  Edited by: super admin only (Permission::Templates).
 */
class Template extends Model
{
    use Audited, BelongsToSite, DuplicatesWithUniqueName, Revisable, TrashesAtomically;

    public const MODES = ['body', 'document', 'json'];

    protected $fillable = ['site_id', 'title', 'name', 'theme_name', 'mode', 'html', 'layout', 'layout_css', 'head_items', 'css', 'js', 'css_enabled', 'js_enabled', 'inline_events', 'fonts', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['head_items' => 'array', 'layout' => 'array', 'layout_css' => 'boolean', 'parts' => 'array', 'css_enabled' => 'boolean', 'js_enabled' => 'boolean', 'inline_events' => 'boolean', 'fonts' => 'array'];
    }

    protected static function booted(): void
    {
        // No return value: a non-null one would stop the model's other saving listeners.
        static::saving(function (self $t): void {
            $t->parts = TemplateParts::extract((string) $t->html);
        });
        // The foreign key no longer stops a move to the trash (a soft delete is only an update), so the rule is kept here.
        static::deleting(function (self $t): void {
            if (Page::withTrashed()->where('template_id', $t->id)->exists()) {
                throw new \LogicException('A template that pages still use cannot be deleted.');
            }
        });
        // The theme folder (zip contents) follows the template through the trash. Closures return nothing: a value would stop the other listeners.
        static::deleted(function (self $t): void {
            $t->isForceDeleting() || app(ThemeFolders::class)->orphan($t);
        });
        static::restored(function (self $t): void {
            app(ThemeFolders::class)->unorphan($t);
        });
        static::forceDeleted(function (self $t): void {
            app(ThemeFolders::class)->purge($t);
        });
    }

    public function pages(): HasMany
    {
        return $this->hasMany(Page::class);
    }

    /** The template every new page gets: named like the page, a json (page-builder) template with the starter layout. */
    public static function starterFor(string $title, string $name, int $siteId): self
    {
        $layout = TemplateLayout::parse(TemplateLayout::STARTER);

        return static::create(['site_id' => $siteId, 'title' => $title, 'name' => $name, 'mode' => 'json', 'layout' => $layout, 'html' => TemplateLayout::html($layout), 'css' => TemplateLayout::STARTER_CSS, 'created_by' => Auth::id(), 'updated_by' => Auth::id()]);
    }
}
