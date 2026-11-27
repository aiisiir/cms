<?php

namespace App\Models\Concerns;

use App\Models\Site;

/**
 * Fills `site_id` (and `language`, when the model has one) on creation.
 *
 * - site_id defaults to the active site (0.0.2 has one; multi-site passes it explicitly).
 * - language defaults to the site's default language: a record/page never exists without a language.
 *   Callers creating content from a page of another language pass that language explicitly.
 *
 * The database still validates the pair (site_id, language) against `locales` (composite FK).
 */
trait BelongsToSite
{
    public static function bootBelongsToSite(): void
    {
        static::creating(function ($m): void {
            $m->site_id ??= Site::defaultId();

            if (in_array('language', $m->getFillable(), true)) {
                $m->language ??= Site::query()->whereKey($m->site_id)->value('default_language');
            }
        });
    }
}
