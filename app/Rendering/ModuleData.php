<?php

namespace App\Rendering;

use App\Models\{Category, Module, Page, Record};
use App\Support\Jalali;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;

/**
 * Builds the data every view receives: ONE naming convention for all modules (decision of the owner).
 * Mustache prints it as {{...}}; the same array is also given as JSON ({{{json}}}) for scripts.
 *
 * module   id, title, show_title, icons (enabled ones only), settings
 * page     id, title, name, slug, url, language, content
 *          ([{MODULE_12}] inside any content is replaced by that module's HTML, see ModuleRenderer)  
 * records  list; each: id, record_title (optional), record_name (required), summary, content, icon, keywords[],
 *          link          ready href: the external source when the owner chose it, else /{page_lang}/{page_slug}/content/{module_id}/{record_slug}
 *          print_url     the record's print page of this module (/{page_lang}/{page_slug}/print/{module_id}/{record_slug})
 *          link_is_external, external_url (the source; empty unless the owner chose "external")
 *          record_slug, record_lang, page_slug, page_lang  (separate on purpose: build any link yourself)
 *          categories[] each: id, title, name (the leaf), root{id,title,name}, branches[{...}], leaf{...}, path ("A / B / C")
 *          attachments{images[],files[],videos[],audios[],featured,has_*} (fields of a file: see attachments()), date{...} (only when the module shows dates),
 *          position (1-based), index (0-based), is_first, is_last, is_odd, is_even
 * flags    has_records, count
 * content / print views (forRecord): module, page, record (one item as above, with date), json.  archive (archive): the list data + pagination
 * date     iso, gregorian, jalali, display (in the locale's calendar), year, month, day, month_name,
 *          jalali_year, jalali_month, jalali_day, jalali_month_name
 *
 * Used by: App\Rendering\ModuleRenderer.  Views are documented in resources/module-views/*.mustache.
 */
final class ModuleData
{
    /** modules.settings.order => [column, direction] */
    public const ORDERS = ['position' => ['position', 'asc'], 'date_desc' => ['record_date', 'desc'], 'date_asc' => ['record_date', 'asc']];

    /** @return array<string, mixed> */
    public static function build(Module $module, Page $page, string $calendar, ?\Closure $expand = null): array
    {
        return self::list($module, $page, $calendar, $expand, self::query($module, $page)->when($module->record_limit, fn ($q, $limit) => $q->limit($limit))->get());
    }

    /**
     * Data of an archive view: the list data of ONE page of records plus `pagination`
     * (current, last, total, per_page, is_lazy, has_prev, has_next, prev_url, next_url, pages[{n, url, is_current}]).
     *
     * @return array<string, mixed>
     */
    public static function archive(Module $module, Page $page, string $calendar, int $number, ?\Closure $expand = null): array
    {
        $query = self::query($module, $page);
        $total = (clone $query)->count();
        $perPage = max(1, $module->archive_per_page);
        $last = self::archiveLastPage($module, $page);
        $url = fn (int $n) => self::archiveUrl($module, $page).($n > 1 ? '?page='.$n : '');
        $data = self::list($module, $page, $calendar, $expand, $query->forPage($number, $perPage)->get());
        $data['pagination'] = [
            'current' => $number, 'last' => $last, 'total' => $total, 'per_page' => $perPage, 'is_lazy' => $module->archive_mode === 'lazy',
            'has_prev' => $number > 1, 'has_next' => $number < $last, 'prev_url' => $number > 1 ? $url($number - 1) : null, 'next_url' => $number < $last ? $url($number + 1) : null,
            'pages' => array_map(fn (int $n) => ['n' => $n, 'url' => $url($n), 'is_current' => $n === $number], range(1, $last)),
        ];
        $data['json'] = json_encode(Arr::except($data, 'json'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return $data;
    }

    public static function archiveLastPage(Module $module, Page $page): int
    {
        return max(1, (int) ceil(self::query($module, $page)->count() / max(1, $module->archive_per_page)));
    }

    public static function archiveUrl(Module $module, Page $page): string
    {
        return '/'.$page->language.'/'.rawurlencode($page->slug).'/archive/'.$module->id;
    }

    /**
     * Data of a content or print view: `module`, `page`, `record` (same fields as a list item, date always present) and `json`.
     * $clean is applied to the page's and the record's content (a record page strips [{MODULE_x}]: modules are not allowed inside a record).
     *
     * @return array<string, mixed>
     */
    public static function forRecord(Module $module, Record $r, Page $page, string $calendar, \Closure $clean): array
    {
        $r->load(['keywords', 'categories', 'attachments']);
        $tree = Category::query()->where('site_id', $page->site_id)->get()->keyBy('id');
        $data = ['module' => self::moduleArray($module), 'page' => self::page($page, $clean), 'record' => self::record($r, 0, 1, $module, true, $calendar, $page, $tree, $clean)];
        $data['json'] = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return $data;
    }

    /**
     * @param  Collection<int, Record>  $records
     * @return array<string, mixed>
     */
    private static function list(Module $module, Page $page, string $calendar, ?\Closure $expand, Collection $records): array
    {
        $tree = Category::query()->where('site_id', $page->site_id)->get()->keyBy('id');
        $count = $records->count();
        $data = [
            'module' => self::moduleArray($module),
            'page' => self::page($page, $expand),
            'records' => $records->values()->map(fn (Record $r, int $i) => self::record($r, $i, $count, $module, $module->show_date, $calendar, $page, $tree, $expand))->all(),
            'has_records' => $count > 0,
            'count' => $count,
        ];
        // HEX flags make the JSON safe inside <script type="application/json"> (no "</script>" can appear).
        $data['json'] = json_encode(Arr::except($data, 'json'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return $data;
    }

    /** @return array<string, mixed> */
    private static function moduleArray(Module $module): array
    {
        return [
            'id' => $module->id,
            'title' => $module->title,
            'show_title' => $module->show_title,
            'icons' => array_values(array_filter($module->icons ?? [], fn ($i) => ($i['enabled'] ?? false) && ($i['icon'] ?? '') !== '')),
            'settings' => $module->settings ?? [],
        ];
    }

    /** @return array<string, mixed> */
    private static function page(Page $page, ?\Closure $expand): array
    {
        return ['id' => $page->id, 'title' => $page->title, 'name' => $page->name, 'slug' => $page->slug, 'url' => '/'.$page->language.'/'.$page->slug, 'language' => $page->language, 'content' => $expand ? $expand($page->content) : $page->content];
    }

    /** Published records of the module's type in the page's language, in the module's order; not yet limited. Chosen categories narrow it (a record in ANY of them); none chosen = all of that type. */
    public static function query(Module $module, Page $page): \Illuminate\Database\Eloquent\Builder
    {
        [$column, $direction] = self::ORDERS[$module->settings['order'] ?? 'position'] ?? self::ORDERS['position'];
        $categoryIds = $module->categories()->pluck('categories.id')->all();

        return Record::query()->forLanguage($page->language)->where('type', $module->type_key)
            ->when($categoryIds !== [], fn ($q) => $q->whereHas('categories', fn ($c) => $c->whereIn('categories.id', $categoryIds)))
            ->with(['keywords', 'categories', 'attachments'])
            ->orderBy($column, $direction)->orderBy('id');
    }

    /** @return array<string, mixed> */
    private static function record(Record $r, int $i, int $count, Module $module, bool $showDate, string $calendar, Page $page, \Illuminate\Support\Collection $tree, ?\Closure $expand): array
    {
        $external = $r->link_mode === 'external' ? self::safeUrl($r->url) : null;
        // Each module owns its content and print pages, so the module is part of the address.
        $base = '/'.$r->language.'/'.rawurlencode($page->slug);
        $detail = $base.'/content/'.$module->id.'/'.rawurlencode($r->slug);

        return [
            'id' => $r->id,
            'record_title' => $r->title,
            'record_name' => $r->name,
            'summary' => $r->summary,
            'content' => $expand ? $expand($r->content) : $r->content,
            'link' => $external ?? $detail,
            'print_url' => $base.'/print/'.$module->id.'/'.rawurlencode($r->slug),
            // Only real http(s) addresses leave the site; paths, mailto: and tel: stay in the same tab.
            'link_is_external' => $external !== null && preg_match('~^https?://~i', $external) === 1,
            'external_url' => $external,
            'record_slug' => $r->slug,
            'record_lang' => $r->language,
            'page_slug' => $page->slug,
            'page_lang' => $page->language,
            'icon' => $r->icon,
            'keywords' => $r->keywords->pluck('word')->all(),
            'categories' => $r->categories->map(fn ($c) => self::category($c, $tree))->all(),
            'attachments' => self::attachments($r),
            'position' => $i + 1,
            'index' => $i,
            'is_first' => $i === 0,
            'is_last' => $i === $count - 1,
            'is_odd' => ($i + 1) % 2 === 1,
            'is_even' => ($i + 1) % 2 === 0,
        ] + ($showDate ? ['date' => self::date($r->record_date, $calendar, $page->language)] : []);
    }

    /**
     * @return array<string, mixed> files grouped by kind in the owner's order, plus the featured image.
     *   Each file: id, type (image|file|video|audio), url, controller_url, file_url, title, name, alt, summary, mime, format,
     *   size, width, height, dimension ("400x300"), duration (seconds), original_name, is_featured.
     *   url follows the site's delivery setting; add ?w=300&h=200 to controller_url for a resized image.
     */
    private static function attachments(Record $r): array
    {
        $groups = ['images' => [], 'files' => [], 'videos' => [], 'audios' => []];
        $featured = null;
        foreach ($r->attachments as $m) {
            $item = [
                'id' => $m->id, 'type' => $m->kind, 'url' => $m->url(), 'controller_url' => $m->controllerUrl(), 'file_url' => $m->fileUrl(),
                'title' => $m->title, 'name' => $m->name, 'alt' => $m->alt, 'summary' => $m->summary,
                'mime' => $m->mime, 'format' => $m->format(), 'size' => $m->size, 'width' => $m->width, 'height' => $m->height,
                'dimension' => $m->width ? $m->width.'x'.$m->height : null, 'duration' => $m->duration,
                'original_name' => $m->original_name, 'is_featured' => (bool) $m->pivot->is_featured,
            ];
            $groups[['image' => 'images', 'file' => 'files', 'video' => 'videos', 'audio' => 'audios'][$m->kind]][] = $item;
            $item['is_featured'] && $featured = $item;
        }

        return $groups + ['featured' => $featured, 'has_featured' => $featured !== null, 'has_images' => $groups['images'] !== [], 'has_files' => $groups['files'] !== [], 'has_videos' => $groups['videos'] !== [], 'has_audios' => $groups['audios'] !== []];
    }

    /** @return array<string, mixed> a category with its whole chain: root, branches in between, leaf, and one merged path */
    public static function category(Category $c, \Illuminate\Support\Collection $tree): array
    {
        $chain = [];
        for ($n = $c; $n !== null && count($chain) < 50; $n = $n->parent_id ? $tree->get($n->parent_id) : null) {
            array_unshift($chain, ['id' => $n->id, 'title' => $n->title, 'name' => $n->name]);
        }

        return $chain[array_key_last($chain)] + [
            'root' => $chain[0],
            'branches' => array_slice($chain, 1, -1),
            'leaf' => $chain[array_key_last($chain)],
            'path' => implode(' / ', array_column($chain, 'title')),
        ];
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
