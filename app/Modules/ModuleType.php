<?php

namespace App\Modules;

/**
 * Describes one kind of module, as registered in ModuleRegistry (the "Module Registry" of the design).
 * Immutable and defined in code; the database only stores instances (table `modules`).
 */
final readonly class ModuleType
{
    /**
     * @param  string  $key  stable identifier stored in modules.type_key
     * @param  string  $label  name shown in the module list of the panel
     * @param  string  $defaultView  file (without extension) in resources/module-views/ used when a module has no view of its own
     * @param  int|null  $defaultLimit  record limit applied to new modules of this type (null = unlimited)
     * @param  string  $icon  Lucide icon name shown on the layout screen cards
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $defaultView,
        public ?int $defaultLimit = null,
        public string $icon = 'box',
    ) {}

    /** Mustache source of the built-in default view. */
    public function defaultViewHtml(): string
    {
        return (string) file_get_contents(resource_path("module-views/{$this->defaultView}.mustache"));
    }
}
