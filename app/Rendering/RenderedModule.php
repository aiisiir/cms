<?php

namespace App\Rendering;

/** Output of ModuleRenderer: the module's HTML plus the css/js of its view (deduplicated by viewKey per page). */
final readonly class RenderedModule
{
    public function __construct(
        public string $html,
        public string $viewKey,
        public ?string $css = null,
        public ?string $js = null,
    ) {}
}
