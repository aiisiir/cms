<?php

namespace App\Models;

use App\Models\Concerns\{Audited, BelongsToSite};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** A named list of records (e.g. "News"); modules display one collection. */
class Collection extends Model
{
    use Audited, BelongsToSite;

    protected $fillable = ['site_id', 'type_key', 'title', 'name', 'detail_view_id'];

    public function detailView(): BelongsTo
    {
        return $this->belongsTo(ModuleView::class, 'detail_view_id');
    }

    public function records(): HasMany
    {
        return $this->hasMany(Record::class);
    }
}
