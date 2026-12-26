<?php

namespace App\Services;

use RuntimeException;

/** A quick-import refused before anything was written; `errors` are the messages shown to the person. */
class ImportException extends RuntimeException
{
    /** @param list<string> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(implode("\n", $errors));
    }
}
