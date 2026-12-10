<?php

namespace App\Rendering;

use Illuminate\Support\Arr;

/**
 * The system view "مشاهده پارامترها" (module setting «inspect»): instead of a view, the module prints everything a view receives,
 * so a view author can see the real variable names before writing one. Shows (1) the data as JSON with only the FIRST real record
 * (long texts shortened) and (2) a table of every variable as it is written in Mustache, with its type and an example.
 * All of it is escaped text; nothing from the data is ever output as HTML. It shows what the public page already shows, so
 * nothing private leaks, but it is a tool for the build phase: switch it off afterwards.
 *
 * Called by: App\Rendering\ModuleRenderer (when module.settings.inspect is on).  Input: the array of ModuleData::build().
 */
final class ModuleInspector
{
    public static function html(array $data): string
    {
        $data = Arr::except($data, 'json');
        $record = $data['records'][0] ?? null;
        $data['records'] = $record === null ? [] : [$record];
        $data = self::shorten($data);

        $rows = [];
        self::paths(Arr::except($data, 'records'), '', $rows);
        $record === null || self::paths(self::shorten($record), 'records.', $rows);

        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $table = collect($rows)->map(fn ($r) => '<tr><td dir="ltr"><code>'.e($r[0]).'</code></td><td>'.e($r[1]).'</td><td dir="auto">'.e($r[2]).'</td></tr>')->implode('');
        $note = $record === null ? '<p>هنوز رکورد منتشرشده‌ای برای این ماژول نیست؛ با یک رکورد منتشرشده ساختار رکورد هم دیده می‌شود. (فهرست اجزای رکورد در توضیح بالای <code>app/Rendering/ModuleData.php</code> هست.)</p>' : '<p>فقط اولین رکورد نشان داده شده؛ در نما با <code>{{#records}}…{{/records}}</code> برای همهٔ رکوردها تکرار می‌شود.</p>';

        return '<section dir="rtl" style="font:14px/1.6 sans-serif;border:2px dashed #888;padding:1rem;margin:1rem 0"><h2>مشاهدهٔ پارامترهای ماژول</h2>'
            .'<p><strong>این نمای سیستمی فقط برای ساختن نمای شماست؛ بعد از دیدن پارامترها در تنظیمات ماژول خاموشش کنید.</strong></p>'.$note
            .'<h3>ساختار کامل (JSON)</h3><pre dir="ltr" style="overflow:auto;background:#f4f4f4;padding:.75rem">'.e($json).'</pre>'
            .'<h3>متغیرها در Mustache</h3><table border="1" cellpadding="4" style="border-collapse:collapse"><tr><th>متغیر</th><th>نوع</th><th>نمونه</th></tr>'.$table.'</table></section>';
    }

    /** long strings cut, so the dump stays readable */
    private static function shorten(mixed $v): mixed
    {
        return is_array($v) ? array_map(self::shorten(...), $v) : (is_string($v) && mb_strlen($v) > 120 ? mb_substr($v, 0, 120).'…' : $v);
    }

    /** @param list<array{string, string, string}> $rows */
    private static function paths(array $data, string $prefix, array &$rows): void
    {
        foreach ($data as $key => $value) {
            if (is_array($value) && array_is_list($value)) {
                $rows[] = [$prefix.$key, 'فهرست ('.count($value).')', '{{#'.$prefix.$key.'}}…{{/'.$prefix.$key.'}}'];
                is_array($value[0] ?? null) && self::paths($value[0], $prefix.$key.'.0.', $rows);
            } elseif (is_array($value)) {
                self::paths($value, $prefix.$key.'.', $rows);
            } else {
                $rows[] = [$prefix.$key, get_debug_type($value), $value === null ? 'null' : (is_bool($value) ? ($value ? 'true' : 'false') : (string) $value)];
            }
        }
    }
}
