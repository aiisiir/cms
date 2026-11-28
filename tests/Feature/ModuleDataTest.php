<?php

namespace Tests\Feature;

use App\Models\{Category, Record};
use App\Rendering\ModuleData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** The data convention every view relies on (title, name, summary, content, url, icon, keywords, date, flags). */
class ModuleDataTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    private function record(int $collection, string $title, array $attrs = []): Record
    {
        return Record::create(['collection_id' => $collection, 'name' => $title, 'title' => $title, 'status' => 'published', ...$attrs]);
    }

    private function data(\App\Models\Module $module, string $language = 'fa', string $calendar = 'jalali'): array
    {
        $page = $this->page('p'.uniqid(), ['language' => $language]);

        return ModuleData::build($module, $page, $calendar);
    }

    public function test_only_published_records_of_the_page_language_and_collection_appear(): void
    {
        $this->site();
        $news = $this->collection('news')->id;
        $other = $this->collection('other')->id;
        $this->record($news, 'fa-ok');
        $this->record($news, 'en-hidden', ['language' => 'en']);
        $this->record($news, 'draft-hidden', ['status' => 'draft']);
        $this->record($other, 'other-hidden');

        $data = $this->data($this->module(attrs: ['collection_id' => $news]));

        $this->assertSame(['fa-ok'], array_column($data['records'], 'title'));
        $this->assertTrue($data['has_records']);
        $this->assertSame(1, $data['count']);
    }

    public function test_a_module_without_a_collection_has_no_records(): void
    {
        $this->site();

        $data = $this->data($this->module());

        $this->assertSame([], $data['records']);
        $this->assertFalse($data['has_records']);
    }

    public function test_position_flags_limit_and_ordering(): void
    {
        $this->site();
        $c = $this->collection()->id;
        foreach ([['a', '2026-01-01'], ['b', '2026-03-01'], ['c', '2026-02-01'], ['d', '2026-04-01']] as $i => [$t, $date]) {
            $this->record($c, $t, ['record_date' => $date, 'position' => $i]);
        }

        $byPosition = $this->data($this->module(attrs: ['collection_id' => $c, 'record_limit' => 3]));
        $this->assertSame(['a', 'b', 'c'], array_column($byPosition['records'], 'title'));
        $this->assertSame([1, 2, 3], array_column($byPosition['records'], 'position'));
        $this->assertSame([0, 1, 2], array_column($byPosition['records'], 'index'));
        $this->assertSame([true, false, false], array_column($byPosition['records'], 'is_first'));
        $this->assertSame([false, false, true], array_column($byPosition['records'], 'is_last'));
        $this->assertSame([true, false, true], array_column($byPosition['records'], 'is_odd'));
        $this->assertSame([false, true, false], array_column($byPosition['records'], 'is_even'));

        $newest = $this->data($this->module(attrs: ['collection_id' => $c, 'settings' => ['order' => 'date_desc']]));
        $this->assertSame(['d', 'b', 'c', 'a'], array_column($newest['records'], 'title'));

        $unknown = $this->data($this->module(attrs: ['collection_id' => $c, 'settings' => ['order' => 'drop table']]));
        $this->assertSame(['a', 'b', 'c', 'd'], array_column($unknown['records'], 'title'), 'unknown order falls back to position');
    }

    public function test_category_filter_keywords_and_categories_are_listed(): void
    {
        $this->site();
        $c = $this->collection()->id;
        $cat = Category::create(['title' => 'Fairs', 'name' => 'fairs']);
        $in = $this->record($c, 'in');
        $this->record($c, 'out');
        $in->categories()->attach($cat);
        $in->syncKeywords(['door', 'window']);

        $data = $this->data($this->module(attrs: ['collection_id' => $c, 'category_id' => $cat->id]));

        $this->assertSame(['in'], array_column($data['records'], 'title'));
        $this->assertEqualsCanonicalizing(['door', 'window'], $data['records'][0]['keywords']);
        $this->assertSame([['id' => $cat->id, 'title' => 'Fairs', 'name' => 'fairs']], $data['records'][0]['categories']);
    }

    public function test_date_exists_only_when_the_module_shows_dates_and_has_both_calendars(): void
    {
        $this->site();
        $c = $this->collection()->id;
        // 2026-03-20 21:00 UTC is already 2026-03-21 00:30 in Tehran: Nowruz 1405.
        $this->record($c, 'x', ['record_date' => '2026-03-20 21:00:00']);

        $off = $this->data($this->module(attrs: ['collection_id' => $c, 'show_date' => false]));
        $this->assertArrayNotHasKey('date', $off['records'][0]);

        $on = $this->data($this->module(attrs: ['collection_id' => $c, 'show_date' => true]));
        $date = $on['records'][0]['date'];
        $this->assertSame('2026-03-21', $date['gregorian']);
        $this->assertSame('1405/01/01', $date['jalali']);
        $this->assertSame('1405/01/01', $date['display']);
        $this->assertSame(['jalali_year' => 1405, 'jalali_month' => 1, 'jalali_day' => 1, 'jalali_month_name' => 'فروردین'], array_intersect_key($date, array_flip(['jalali_year', 'jalali_month', 'jalali_day', 'jalali_month_name'])));
        $this->assertSame([2026, 3, 21], [$date['year'], $date['month'], $date['day']]);

        $gregorian = $this->data($this->module(attrs: ['collection_id' => $c, 'show_date' => true]), 'en', 'gregorian');
        $this->assertSame([], $gregorian['records'], 'the English page shows no Persian record');
    }

    public function test_display_follows_the_locale_calendar(): void
    {
        $date = ModuleData::date(new \DateTimeImmutable('2026-03-20 21:00:00', new \DateTimeZone('UTC')), 'gregorian', 'en');

        $this->assertSame('2026-03-21', $date['display']);
        $this->assertSame('1405/01/01', $date['jalali']);
        $this->assertStringStartsWith('2026-03-21T00:30:00', $date['iso']);
    }

    public function test_json_is_valid_and_cannot_close_a_script_tag(): void
    {
        $this->site();
        $c = $this->collection()->id;
        $this->record($c, '</script><img src=x onerror=alert(1)> & "q"');

        $data = $this->data($this->module(attrs: ['collection_id' => $c]));

        $this->assertStringNotContainsString('<', $data['json']);
        $this->assertSame('</script><img src=x onerror=alert(1)> & "q"', json_decode($data['json'], true)['records'][0]['title']);
        $this->assertArrayNotHasKey('json', json_decode($data['json'], true));
    }

    public function test_unsafe_urls_are_dropped_and_safe_ones_kept(): void
    {
        foreach (['https://a.test/x', 'http://a.test', '/fa/about', '#top', 'mailto:a@b.test', 'tel:+98', ' https://a.test '] as $ok) {
            $this->assertNotNull(ModuleData::safeUrl($ok), $ok);
        }
        foreach (['javascript:alert(1)', 'JaVaScRiPt:x', 'data:text/html,x', '//evil.test', 'vbscript:x', '', null] as $bad) {
            $this->assertNull(ModuleData::safeUrl($bad), (string) $bad);
        }
    }

    public function test_link_parts_are_separate_fields_and_only_an_external_http_source_links(): void
    {
        $this->site();
        $c = $this->collection()->id;
        $this->record($c, 'detail', ['name' => 'My post', 'url' => 'https://example.org/src', 'position' => 1]);
        $this->record($c, 'external', ['url' => 'https://example.org/src', 'link_mode' => 'external', 'position' => 2]);
        $this->record($c, 'unsafe', ['url' => 'javascript:alert(1)', 'link_mode' => 'external', 'position' => 3]);
        $this->record($c, 'Same', ['position' => 4, 'title' => null]);
        $this->record($c, 'Same', ['position' => 5]);

        $page = $this->page('news-page');
        $data = ModuleData::build($this->module(attrs: ['collection_id' => $c]), $page, 'jalali');
        [$d, $e, $u, $s1, $s2] = $data['records'];

        $this->assertSame(['My post', 'my-post', 'fa', 'news-page', 'fa'], [$d['record_name'], $d['record_slug'], $d['record_lang'], $d['page_slug'], $d['page_lang']]);
        $this->assertFalse($d['link_is_external']);          // detail mode: the source never becomes the link
        $this->assertTrue($e['link_is_external']);
        $this->assertNull($u['url']);                        // javascript: is dropped
        $this->assertFalse($u['link_is_external']);
        $this->assertSame(['same', 'same-2'], [$s1['record_slug'], $s2['record_slug']]); // equal names, unique slugs
    }
}
