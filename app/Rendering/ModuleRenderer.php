<?php

namespace App\Rendering;

use App\Models\{Module, ModuleView, Page, Record};
use App\Modules\ModuleRegistry;
use App\Support\Diag;
use Mustache\Engine;
use Throwable;

/**
 * Renders one module: its view (custom, else the type's default) with the data from ModuleData.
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
    public function render(Module $module, Page $page, string $calendar, ?RenderContext $context = null): ?string
    {
        $context ??= new RenderContext;
        $view = $module->view;
        $context->stack[] = $module->id;

        try {
            $html = $this->mustache->render(
                $view?->html ?? $module->type()->defaultViewHtml(),
                ModuleData::build($module, $page, $calendar, fn (?string $content) => $this->expand($content, $page, $calendar, $context)),
            );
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

    /**
     * Renders ONE record with the module's content view or, for $kind 'print', its print view (else the built-in view of that
     * kind). Modules cannot be embedded in a record: [{MODULE_x}] in its text is removed. Null when the view is broken (logged like a module's).
     */
    public function renderRecord(Module $module, Record $record, Page $page, string $calendar, RenderContext $context, string $kind = 'content'): ?string
    {
        $clean = fn (?string $content) => $content === null ? null : preg_replace('/\[\{MODULE_\d+\}\]/', '', $content);

        return $this->renderKind($module, $kind, fn () => ModuleData::forRecord($module, $record, $page, $calendar, $clean), $context, ['record_id' => $record->id, 'page_id' => $page->id]);
    }

    /** Renders page $number of the module's archive with its archive view (else the built-in one); the lazy script is added in lazy mode. */
    public function renderArchive(Module $module, Page $page, string $calendar, int $number, RenderContext $context): ?string
    {
        $context->stack[] = $module->id;
        try {
            $html = $this->renderKind($module, 'archive', fn () => ModuleData::archive($module, $page, $calendar, $number, fn (?string $content) => $this->expand($content, $page, $calendar, $context)), $context, ['page_id' => $page->id]);
        } finally {
            array_pop($context->stack);
        }
        $html !== null && $module->archive_mode === 'lazy' && $context->js['archive-lazy'] = ModuleRegistry::lazyJs();

        return $html;
    }

    /** The view a module uses for a kind: view (list), contentView, archiveView, printView; null = the built-in one. */
    public static function viewOf(Module $module, string $kind): ?ModuleView
    {
        return $module->{['list' => 'view', 'content' => 'contentView', 'archive' => 'archiveView', 'print' => 'printView'][$kind]};
    }

    /** Mustache render of one kind of view with data built lazily (so a data error is caught and logged too). */
    private function renderKind(Module $module, string $kind, \Closure $data, RenderContext $context, array $ids): ?string
    {
        $view = self::viewOf($module, $kind);
        try {
            $html = $this->mustache->render($view?->html ?? ModuleRegistry::kindHtml($kind), $data());
        } catch (Throwable $e) {
            $context->errors[] = ['module_id' => $module->id, 'code' => Diag::report($e, $ids + ['module_id' => $module->id, 'view_id' => $view?->id])];

            return null;
        }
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
