<?php

namespace App\Models;

use App\Models\Concerns\{Audited, BelongsToSite, DuplicatesWithUniqueName, Revisable, TrashesAtomically};
use Illuminate\Database\Eloquent\Model;

/**
 * "نما": how a module prints its data. Mustache html + optional css + js, written by the super admin.
 * Presets (is_preset) ship with the CMS and are meant to be duplicated, not edited. Versioned.
 * Table `views`; the class is not called View to avoid clashing with Laravel's View facade.
 *
 * Rendered by: App\Rendering\ModuleRenderer.  Data it receives: App\Rendering\ModuleData.
 */
class ModuleView extends Model
{
    use Audited, BelongsToSite, DuplicatesWithUniqueName, Revisable, TrashesAtomically;

    protected $table = 'views';

    protected $fillable = ['site_id', 'title', 'name', 'module_type', 'is_preset', 'html', 'css', 'js', 'settings_schema', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['is_preset' => 'boolean', 'settings_schema' => 'array'];
    }
}
