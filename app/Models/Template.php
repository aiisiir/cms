<?php

namespace App\Models;

use App\Models\Concerns\{Audited, BelongsToSite, DuplicatesWithUniqueName, Revisable};
use App\Support\TemplateParts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A page layout written by the super admin: markup with `[{PART_name}]` placeholders (either just the body
 * or, in mode `document`, the whole HTML page), structured head items, and an internal stylesheet/script,
 * each switchable. Versioned (Revisable), so this row
 * is always the current version. `parts` is derived from `html` on every save and is what the
 * "hidden parts and modules" check compares placements against.
 *
 * Printed by: App\Rendering\PageRenderer.  Edited by: super admin only (Permission::Templates).
 */
class Template extends Model
{
    use Audited, BelongsToSite, DuplicatesWithUniqueName, Revisable;

    public const MODES = ['body', 'document'];

    protected $fillable = ['site_id', 'title', 'name', 'mode', 'html', 'layout', 'head_items', 'css', 'js', 'css_enabled', 'js_enabled', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['head_items' => 'array', 'layout' => 'array', 'parts' => 'array', 'css_enabled' => 'boolean', 'js_enabled' => 'boolean'];
    }

    protected static function booted(): void
    {
        // No return value: a non-null one would stop the model's other saving listeners.
        static::saving(function (self $t): void {
            $t->parts = TemplateParts::extract((string) $t->html);
        });
    }

    public function pages(): HasMany
    {
        return $this->hasMany(Page::class);
    }
}
