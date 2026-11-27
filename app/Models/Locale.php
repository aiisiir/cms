<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One language of a site with its own direction, calendar and font token. Parent key of every (site_id, language) pair. */
class Locale extends Model
{
    protected $fillable = ['site_id', 'code', 'name', 'direction', 'calendar', 'font_token', 'is_default', 'is_active'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_active' => 'boolean'];
    }
}
