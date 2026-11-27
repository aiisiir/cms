<?php

namespace App\Models\Concerns;

use App\Support\HtmlSanitizer;

trait SanitizesContent
{
    public static function bootSanitizesContent(): void
    {
        static::saving(fn ($m) => $m->content = HtmlSanitizer::clean($m->content));
    }
}
