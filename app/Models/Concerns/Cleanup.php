<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Registers "the item is really gone" cleanup (history, pivots, ...). For models with soft deletes that is the
 * forceDeleted event (moving to the trash must keep history, categories, keywords and attachments), for the others
 * the deleted event.
 * Used by: Revisable, Taxonomy, HasMedia.
 */
trait Cleanup
{
    protected static function onGone(\Closure $cleanup): void
    {
        in_array(SoftDeletes::class, class_uses_recursive(static::class), true) ? static::forceDeleted($cleanup) : static::deleted($cleanup);
    }
}
