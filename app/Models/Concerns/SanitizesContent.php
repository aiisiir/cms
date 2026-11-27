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
        static::saving(fn ($m) => $m->content = HtmlSanitizer::clean($m->content));
    }
}
