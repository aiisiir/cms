<?php

namespace App\Rendering;

/**
 * State shared by everything rendered for ONE page: which modules are being rendered right now (to stop
 * loops), the css/js their views contribute (each view once) and the problems met on the way.
 *
 * Created by: PageRenderer (one per page).  Used by: ModuleRenderer, including for modules embedded
 * in content with [{MODULE_12}].
 */
final class RenderContext
{
    /** A module may embed a module that embeds a module (3 levels); deeper is cut off. */
    public const MAX_DEPTH = 3;

    /** @var list<int> ids of the modules being rendered, outermost first */
    public array $stack = [];

    /** @var array<string, string> view key => css */
    public array $css = [];

    /** @var array<string, string> view key => js */
    public array $js = [];

    /**
     * What went wrong, for the panel's page preview: {module_id, code} for a broken view (code = Diag
     * reference), {module_id, embedded_id, error} for a loop, a too deep nesting or a missing/disabled module.
     *
     * @var list<array<string, mixed>>
     */
    public array $errors = [];
}
