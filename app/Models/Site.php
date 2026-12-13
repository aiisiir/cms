<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A website served by this installation (one in 0.0.2). `defaultId()` resolves the active site for new content. */
class Site extends Model
{
    protected $fillable = ['name', 'domain', 'default_language', 'is_active', 'builder_css'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'builder_css' => 'boolean'];
    }

    /** 0.0.2 runs a single site; multi-site later only needs to pass site_id explicitly. */
    public static function defaultId(): int
    {
        return (int) static::query()->where('is_active', true)->orderBy('id')->value('id');
    }
}
