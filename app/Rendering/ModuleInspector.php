<?php

namespace App\Rendering;

use Illuminate\Support\Arr;

/**
 * The «parameters view»: one small box per module (name · part · category, a chevron opens it) holding ONE compact JSON of everything a view
 * receives: the module, the page, every real record, and ONE complete TEST record (`sample_record`) that carries every field and every kind of
 * attachment a record can have. That makes it enough to hand to an AI ("write the Mustache for this"), even when the module has no records yet.
 * It is escaped text; nothing from the data is ever output as HTML. It shows what the public page already shows, so
 * nothing private leaks, but it is a tool for the build phase: switch it off afterwards.
 *
 * Two ways in, same box: the system view of a module without a view (html()), and the default view (Mustache `{{inspect_json}}`, see HTML).
 * Called by: App\Rendering\ModuleRenderer, App\Services\ModuleScaffold.  Input: the array of ModuleData::build().
 */
final class ModuleInspector
{
    private const CHEVRON = '<svg class="cms-inspect-chevron" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>';

    /** The default view's Mustache: same box as html(), the JSON comes from {{inspect_json}} (escaped by Mustache). */
    public const HTML = '<details class="cms-inspect" dir="ltr"><summary title="مشاهدهٔ پارامترهای ماژول (فقط برای ساخت نما؛ بعدش خاموشش کنید)">'.self::CHEVRON.'<strong dir="auto">{{module.title}}</strong><span>{{module.type}}</span><span>part: {{module.part}}</span>{{#module.categories}}<span dir="auto">{{path}}</span>{{/module.categories}}</summary><pre>{{inspect_json}}</pre></details>';

    /** Printed once per page through the render context (a style="" attribute would be blocked by the page's CSP). */
    public const CSS = '.cms-inspect{margin:.5rem 0;border:1px dashed currentColor;border-radius:.4rem;font:12px/1.4 monospace}.cms-inspect summary{display:flex;flex-wrap:wrap;align-items:center;gap:.25rem .75rem;padding:.35rem .5rem;cursor:pointer;list-style:none}.cms-inspect summary::-webkit-details-marker{display:none}.cms-inspect summary span{opacity:.7}.cms-inspect-chevron{transition:transform .15s}.cms-inspect[open] .cms-inspect-chevron{transform:rotate(180deg)}.cms-inspect pre{max-block-size:14rem;overflow:auto;margin:0;padding:.5rem;border-top:1px dashed currentColor;white-space:pre-wrap;word-break:break-all}';

    public static function html(array $data): string
    {
        $m = $data['module'] ?? [];
        $cats = implode('', array_map(fn ($c) => '<span dir="auto">'.e($c['path'] ?? '').'</span>', $m['categories'] ?? []));

        return '<details class="cms-inspect" dir="ltr"><summary title="مشاهدهٔ پارامترهای ماژول (فقط برای ساخت نما؛ بعدش خاموشش کنید)">'.self::CHEVRON
            .'<strong dir="auto">'.e($m['title'] ?? '').'</strong><span>'.e($m['type'] ?? '').'</span><span>part: '.e($m['part'] ?? '').'</span>'.$cats
            .'</summary><pre>'.e(self::json($data)).'</pre></details>';
    }

    /** The one compact JSON: the view's data without the duplicate `json`, plus the complete test record. */
    public static function json(array $data): string
    {
        $data = Arr::except($data, ['json', 'inspect_json']);
        $data['sample_record'] = self::sampleRecord($data['module']['type'] ?? 'news', $data['page']['language'] ?? 'fa', $data['page']['slug'] ?? 'test-page', (int) ($data['module']['id'] ?? 0));

        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * One TEST record with every field of a real one (same names as ModuleData::record) and one file of every kind. Names and texts say «تستی»,
     * so nobody mistakes it for content. `date` is always present here (a real record has it only when the module shows dates).
     *
     * @return array<string, mixed>
     */
    public static function sampleRecord(string $type, string $language, string $pageSlug, int $moduleId): array
    {
        $file = fn (int $id, string $kind, string $name, string $mime, array $more = []) => $more + [
            'id' => $id, 'type' => $kind, 'url' => "/media/test/{$name}", 'controller_url' => "/media/{$id}/{$name}", 'file_url' => "/storage/media/test/{$name}",
            'title' => "{$name} (تستی)", 'name' => $name, 'alt' => "توضیح جایگزین تستی {$kind}", 'summary' => "خلاصهٔ تستی {$kind}",
            'mime' => $mime, 'format' => strtoupper(pathinfo($name, PATHINFO_EXTENSION)), 'size' => 123456, 'width' => null, 'height' => null,
            'dimension' => null, 'duration' => null, 'original_name' => $name, 'is_featured' => false,
        ];
        $image = fn (int $id, string $name, bool $featured) => $file($id, 'image', $name, 'image/jpeg', ['width' => 1200, 'height' => 800, 'dimension' => '1200x800', 'is_featured' => $featured]);
        $images = [$image(9001, 'test-image-1.jpg', true), $image(9002, 'test-image-2.jpg', false)];
        $external = $type === 'link';
        $categoryRoot = ['id' => 9101, 'title' => 'ریشهٔ تستی', 'name' => 'test-root'];
        $categoryLeaf = ['id' => 9103, 'title' => 'دستهٔ تستی', 'name' => 'test-leaf'];

        return [
            'id' => 9000,
            'record_title' => 'عنوان تستی رکورد',
            'record_name' => 'نام تستی رکورد',
            'summary' => 'این یک خلاصهٔ تستی است؛ داده‌ٔ واقعی نیست.',
            'content' => '<p>این <strong>متن تستی</strong> رکورد است؛ داده‌ٔ واقعی نیست.</p>',
            'link' => $external ? 'https://example.com/test' : "/{$language}/{$pageSlug}/content/{$moduleId}/test-record",
            'link_is_external' => $external,
            'external_url' => $external ? 'https://example.com/test' : null,
            'record_slug' => 'test-record',
            'record_lang' => $language,
            'page_slug' => $pageSlug,
            'page_lang' => $language,
            'icon' => 'star',
            'keywords' => ['کلیدواژهٔ تستی ۱', 'کلیدواژهٔ تستی ۲'],
            'categories' => [$categoryLeaf + ['root' => $categoryRoot, 'branches' => [['id' => 9102, 'title' => 'شاخهٔ تستی', 'name' => 'test-branch']], 'leaf' => $categoryLeaf, 'path' => 'ریشهٔ تستی / شاخهٔ تستی / دستهٔ تستی']],
            'attachments' => [
                'images' => $images,
                'files' => [$file(9003, 'file', 'test-catalog.pdf', 'application/pdf')],
                'videos' => [$file(9004, 'video', 'test-video.mp4', 'video/mp4', ['width' => 1280, 'height' => 720, 'dimension' => '1280x720', 'duration' => 95])],
                'audios' => [$file(9005, 'audio', 'test-audio.mp3', 'audio/mpeg', ['duration' => 180])],
                'featured' => $images[0], 'cover' => $images[0],
                'has_featured' => true, 'has_images' => true, 'has_files' => true, 'has_videos' => true, 'has_audios' => true,
            ],
            'position' => 1, 'index' => 0, 'is_first' => true, 'is_last' => true, 'is_odd' => true, 'is_even' => false,
            'date' => ModuleData::date(new \DateTimeImmutable('2026-01-15 07:00:00', new \DateTimeZone('UTC')), 'jalali', $language),
        ];
    }
}
