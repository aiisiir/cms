<?php

namespace App\Rendering;

use App\Models\{Module, Page, Record};
use App\Support\Jalali;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;

/**
 * Builds the data every view receives: ONE naming convention for all modules (decision of the owner).
 * Mustache prints it as {{...}}; the same array is also given as JSON ({{{json}}}) for scripts.
 *
 * module   id, title, show_title, icons (enabled ones only), settings
 * page     id, title, name, slug, url, language  (page.slug + record.name build a content-page link in a view)
 * records  list; each: id, title, name (= content slug), summary, content, url (external source), icon, language,
 *          link_mode (detail|external), link (the href the click should follow, per link_mode), link_is_external,
 *          detail_url (/{lang}/{page.slug}/{name}, null without a name), has_url, keywords[], categories[],
 *          attachments{images[],files[],videos[],audios[],has_*}, date{...} (only when the module shows dates),
 *          position (1-based), index (0-based), is_first, is_last, is_odd, is_even
 * flags    has_records, count
 * date     iso, gregorian, jalali, display (in the locale's calendar), year, month, day, month_name,
 *          jalali_year, jalali_month, jalali_day, jalali_month_name
 *
 * Used by: App\Rendering\ModuleRenderer.  Views are documented in resources/module-views/*.mustache.
 */
final class ModuleData
{
    /** modules.settings.order => [column, direction] */
    private const ORDERS = ['position' => ['position', 'asc'], 'date_desc' => ['record_date', 'desc'], 'date_asc' => ['record_date', 'asc']];

    /** @return array<string, mixed> */
    public static function build(Module $module, Page $page, string $calendar): array
    {
        $records = self::records($module, $page);
        $count = $records->count();

        $data = [
            'module' => [
                'id' => $module->id,
                'title' => $module->title,
                'show_title' => $module->show_title,
                'icons' => array_values(array_filter($module->icons ?? [], fn ($i) => ($i['enabled'] ?? false) && ($i['icon'] ?? '') !== '')),
                'settings' => $module->settings ?? [],
            ],
            'page' => ['id' => $page->id, 'title' => $page->title, 'name' => $page->name, 'slug' => $page->slug, 'url' => '/'.$page->language.'/'.$page->slug, 'language' => $page->language],
            'records' => $records->values()->map(fn (Record $r, int $i) => self::record($r, $i, $count, $module->show_date, $calendar, $page))->all(),
            'has_records' => $count > 0,
            'count' => $count,
        ];
        // HEX flags make the JSON safe inside <script type="application/json"> (no "</script>" can appear).
        $data['json'] = json_encode(Arr::except($data, 'json'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return $data;
    }

    /** @return Collection<int, Record> published records of the module's collection in the page's language */
    private static function records(Module $module, Page $page): Collection
    {
        if ($module->collection_id === null) {
            return new Collection;
        }
        [$column, $direction] = self::ORDERS[$module->settings['order'] ?? 'position'] ?? self::ORDERS['position'];

        // shortcut: the category filter matches that exact category, not its sub-categories; include descendants when the panel needs it.
        return Record::query()->forLanguage($page->language)->where('collection_id', $module->collection_id)
            ->when($module->category_id, fn ($q, $id) => $q->whereHas('categories', fn ($c) => $c->where('categories.id', $id)))
            ->with(['keywords', 'categories'])
            ->orderBy($column, $direction)->orderBy('id')
            ->when($module->record_limit, fn ($q, $limit) => $q->limit($limit))
            ->get();
    }

    /** @return array<string, mixed> */
    private static function record(Record $r, int $i, int $count, bool $showDate, string $calendar, Page $page): array
    {
        $source = self::safeUrl($r->url);
        // The content page lives under the page the module is shown on; needs the record's name as its slug.
        $detail = $r->name ? '/'.$page->language.'/'.rawurlencode($page->slug).'/'.rawurlencode($r->name) : null;
        $external = $r->link_mode === 'external';

        return [
            'id' => $r->id,
            'title' => $r->title,
            'name' => $r->name,
            'summary' => $r->summary,
            'content' => $r->content,
            'url' => $source,
            'has_url' => $source !== null,
            'link_mode' => $r->link_mode,
            'link' => $external ? $source : $detail,
            // Only real http(s) addresses leave the site; paths, mailto: and tel: stay in the same tab.
            'link_is_external' => $external && $source !== null && preg_match('~^https?://~i', $source) === 1,
            'detail_url' => $detail,
            'icon' => $r->icon,
            'language' => $r->language,
            'keywords' => $r->keywords->pluck('word')->all(),
            'categories' => $r->categories->map(fn ($c) => ['id' => $c->id, 'title' => $c->title, 'name' => $c->name])->all(),
            // Filled from media_assets in M3; the shape is final so views written now keep working.
            'attachments' => ['images' => [], 'files' => [], 'videos' => [], 'audios' => [], 'has_images' => false, 'has_files' => false, 'has_videos' => false, 'has_audios' => false],
            'position' => $i + 1,
            'index' => $i,
            'is_first' => $i === 0,
            'is_last' => $i === $count - 1,
            'is_odd' => ($i + 1) % 2 === 1,
            'is_even' => ($i + 1) % 2 === 0,
        ] + ($showDate ? ['date' => self::date($r->record_date, $calendar, $page->language)] : []);
    }

    /** @return array<string, mixed> the stored UTC instant as the calendar day of the display timezone, in both calendars */
    public static function date(\DateTimeInterface $utc, string $calendar, string $language): array
    {
        $d = CarbonImmutable::instance($utc)->setTimezone(config('cms.display_timezone'))->locale($language);
        [$jy, $jm, $jd] = Jalali::fromGregorian((int) $d->format('Y'), (int) $d->format('n'), (int) $d->format('j'));
        $jalali = Jalali::format($d, 'Y/m/d');

        return [
            'iso' => $d->toIso8601String(),
            'gregorian' => $d->format('Y-m-d'),
            'jalali' => $jalali,
            'display' => $calendar === 'jalali' ? $jalali : $d->format('Y-m-d'),
            'year' => (int) $d->format('Y'),
            'month' => (int) $d->format('n'),
            'day' => (int) $d->format('j'),
            'month_name' => $d->monthName,
            'jalali_year' => $jy,
            'jalali_month' => $jm,
            'jalali_day' => $jd,
            'jalali_month_name' => Jalali::format($d, 'F'),
        ];
    }

    /** Links from editors may only be http(s), mailto, tel, a site path or an anchor; anything else (javascript:, data:) is dropped. */
    public static function safeUrl(?string $url): ?string
    {
        $url = trim((string) $url);

        return preg_match('~^(https?://|mailto:|tel:|/(?!/)|#)~i', $url) ? $url : null;
    }
}
