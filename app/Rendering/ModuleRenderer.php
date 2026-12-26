<?php

namespace App\Rendering;

use App\Models\{Module, Page};
use App\Support\Diag;
use Mustache\Engine;
use Throwable;

/**
 * Renders one module: its view with the data from ModuleData. A module without a view shows the system view «مشاهده پارامترها» (ModuleInspector).
 * A broken view (syntax error, unknown partial) must not take the whole page down: the error is
 * reported to the error log (App\Support\Diag) and the module is simply left out.
 *
 * Embedding: the `content` of records and pages may contain [{MODULE_12}] (12 = the module's id, copied
 * from the panel). It is replaced by that module's HTML while the data is built, so the module also
 * shows inside {{{json}}} safely. A module that (directly or indirectly) embeds itself, nesting deeper
 * than RenderContext::MAX_DEPTH, or a missing/disabled module, is replaced by nothing and noted in the context.
 *
 * Called by: App\Rendering\PageRenderer.  Calls: ModuleData, Mustache\Engine (bound in AppServiceProvider).
 */
final class ModuleRenderer
{
    public function __construct(private readonly Engine $mustache) {}

    /** @return string|null the module's HTML; null when its view is broken. Its css/js go to the context. */
    public function render(Module $module, Page $page, string $calendar, ?RenderContext $context = null, ?string $part = null): ?string
    {
        $context ??= new RenderContext;
        $view = $module->view;
        $context->stack[] = $module->id;

        try {
            if (($module->settings['inspect'] ?? false) || $view === null) { // system view «مشاهده پارامترها»: also the default of every module without its own view
                $context->css['inspect'] = ModuleInspector::CSS;

                return ModuleInspector::html(ModuleData::build($module, $page, $calendar, null, $part));
            }
            $data = ModuleData::build($module, $page, $calendar, fn (?string $content) => $this->expand($content, $page, $calendar, $context), $part);
            // {{inspect_json}} is the parameters view's variable: built only for a view that asks for it.
            str_contains($view->html, 'inspect_json') && $data['inspect_json'] = ModuleInspector::json($data);
            $html = $this->mustache->render($view->html, $data);
        } catch (Throwable $e) {
            // The code and the module/page ids let the super admin find this exact failure in the error log.
            $context->errors[] = ['module_id' => $module->id, 'code' => Diag::report($e, ['module_id' => $module->id, 'page_id' => $page->id, 'view_id' => $view?->id])];

            return null;
        } finally {
            array_pop($context->stack);
        }

        // A view's css/js is added once per page however many modules share the view.
        $view?->css && $context->css['view-'.$view->id] = $view->css;
        $view?->js && $context->js['view-'.$view->id] = $view->js;

        return $html;
    }

    /** Replaces every [{MODULE_id}] in $content with that module's HTML (also used by PageRenderer for a raw page's content). */
    public function expand(?string $content, Page $page, string $calendar, RenderContext $context): ?string
    {
        if ($content === null || ! str_contains($content, '[{MODULE_')) {
            return $content;
        }

        return preg_replace_callback('/\[\{MODULE_(\d+)\}\]/', function (array $m) use ($page, $calendar, $context): string {
            $id = (int) $m[1];
            $error = fn (string $why) => $context->errors[] = ['module_id' => end($context->stack), 'embedded_id' => $id, 'error' => $why];

            if (in_array($id, $context->stack, true)) {
                $error('loop');

                return '';
            }
            if (count($context->stack) >= RenderContext::MAX_DEPTH) {
                $error('too deep');

                return '';
            }
            $module = Module::query()->with('view')->where(['site_id' => $page->site_id, 'is_enabled' => true])->find($id);
            if ($module === null) {
                $error('missing or disabled');

                return '';
            }

            return $this->render($module, $page, $calendar, $context) ?? '';
        }, $content);
    }
}
