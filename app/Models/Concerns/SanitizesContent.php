<?php

namespace App\Models\Concerns;

use App\Support\HtmlSanitizer;

/**
 * Cleans the `content` column (editor HTML) with the allow-list sanitizer before every save, so
 * stored content is already safe and views may print it with {{{content}}} (no escaping).
 */
trait SanitizesContent
{
    public static function bootSanitizesContent(): void
    {
        // Returns nothing on purpose: a non-null return value would stop the model's other saving listeners.
        static::saving(function ($m): void {
            $m->content = HtmlSanitizer::clean($m->content);
        });
    }
}
