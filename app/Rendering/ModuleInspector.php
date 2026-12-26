<?php

namespace App\Rendering;

use Illuminate\Support\Arr;

/**
 * The system view "مشاهده پارامترها" (module setting «inspect»): instead of a view, the module prints everything a view receives
 * as ONE compact JSON text (every record, nothing shortened) in a small scrolling box, so a view author can see the real variable names before writing one.
 * It is escaped text; nothing from the data is ever output as HTML. It shows what the public page already shows, so
 * nothing private leaks, but it is a tool for the build phase: switch it off afterwards.
 *
 * Called by: App\Rendering\ModuleRenderer (when module.settings.inspect is on).  Input: the array of ModuleData::build().
 */
final class ModuleInspector
{
    /** Printed once per page through the render context (a style="" attribute would be blocked by the page's CSP). */
    public const CSS = '.cms-inspect{margin:.5rem 0;padding:.5rem;border:1px dashed currentColor;font:12px/1.4 monospace}.cms-inspect pre{max-block-size:12rem;overflow:auto;margin:.25rem 0 0;white-space:pre-wrap;word-break:break-all}';

    public static function html(array $data): string
    {
        $json = json_encode(Arr::except($data, 'json'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return '<section class="cms-inspect" dir="ltr"><strong dir="rtl">مشاهدهٔ پارامترهای ماژول (فقط برای ساخت نما؛ بعدش خاموشش کنید)</strong><pre>'.e($json).'</pre></section>';
    }
}
