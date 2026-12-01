<?php

namespace App\Rendering;

use App\Models\{Locale, Module, Page, Record, Site};

/**
 * Preview of ONE module (a kind of its views) alone in a bare document, for the panel: the module screen and the view screen.
 * It uses a stand-in page (site default language, slug "preview"), so links point to /{lang}/preview/...; nothing is saved.
 *
 * Called by: ModuleAdminController::preview(), ViewAdminController::preview().  Result goes to resources/views/site/document.blade.php.
 */
final class Preview
{
    public function __construct(private readonly ModuleRenderer $modules, private readonly PageRenderer $pages) {}

    /** @return array<string, mixed> the shell variables of site.document */
    public function module(Module $module, string $kind, ?int $recordId = null, int $number = 1): array
    {
        $site = Site::defaultId();
        $language = (string) Site::query()->whereKey($site)->value('default_language');
        $locale = Locale::query()->where(['site_id' => $site, 'code' => $language])->first();
        $calendar = $locale?->calendar ?? 'gregorian';
        $page = new Page(['site_id' => $site, 'language' => $language, 'name' => 'preview', 'slug' => 'preview']);
        $context = new RenderContext;

        $body = match ($kind) {
            'list' => $this->modules->render($module, $page, $calendar, $context),
            'archive' => $this->modules->renderArchive($module, $page, $calendar, max(1, min($number, ModuleData::archiveLastPage($module, $page))), $context),
            default => ($record = $recordId ? Record::query()->find($recordId) : ModuleData::query($module, $page)->first())
                ? $this->modules->renderRecord($module, $record, $page, $calendar, $context, $kind)
                : '<p>این ماژول رکوردی برای نمایش ندارد (دسته‌بندی را در ماژول انتخاب کنید و رکوردی منتشر کنید).</p>',
        };
        $body ??= '<p>نما خطا داد؛ کد خطا در «خطاها» ثبت شد: '.e(collect($context->errors)->pluck('code')->filter()->implode(', ')).'</p>';

        return $this->pages->bare($language, $locale?->direction ?? 'ltr', (string) ($module->title ?: '#'.$module->id), $body, $context);
    }
}
