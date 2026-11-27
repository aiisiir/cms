<?php

namespace App\Models\Concerns;

use App\Models\Site;

trait BelongsToSite
{
    public static function bootBelongsToSite(): void
    {
        static::creating(function ($m): void {
            $m->site_id ??= Site::defaultId();
            // A record or page without a language takes the site's default language.
            if (in_array('language', $m->getFillable(), true)) {
                $m->language ??= Site::query()->whereKey($m->site_id)->value('default_language');
            }
        });
    }
}
