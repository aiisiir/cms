<?php

namespace App\Models;

use App\Models\Concerns\{Audited, BelongsToSite};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A named list of records (e.g. "News"); modules display one collection. */
class Collection extends Model
{
    use Audited, BelongsToSite;

    protected $fillable = ['site_id', 'type_key', 'title', 'name'];

    public function records(): HasMany
    {
        return $this->hasMany(Record::class);
    }
}
