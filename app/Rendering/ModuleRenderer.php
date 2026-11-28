<?php

namespace App\Rendering;

use App\Models\{Module, Page};
use Mustache\Engine;
use Throwable;

/**
 * Renders one module: its view (custom, else the type's default) with the data from ModuleData.
 * A broken view (syntax error, unknown partial) must not take the whole page down: the error is
 * reported to the log and the module is simply left out.
 *
 * Called by: App\Rendering\PageRenderer.  Calls: ModuleData, Mustache\Engine (bound in AppServiceProvider).
 */
final class ModuleRenderer
{
    public function __construct(private readonly Engine $mustache) {}

    public function render(Module $module, Page $page, string $calendar): ?RenderedModule
    {
        $view = $module->view;

        try {
            $html = $this->mustache->render($view?->html ?? $module->type()->defaultViewHtml(), ModuleData::build($module, $page, $calendar));
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        return new RenderedModule($html, $view ? 'view-'.$view->id : 'default-'.$module->type_key, $view?->css, $view?->js);
    }
}
