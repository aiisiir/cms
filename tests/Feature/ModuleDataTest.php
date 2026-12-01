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
        return $this->makeRecord($collection, ['name' => $title, 'title' => $title, 'status' => 'published', ...$attrs]);
    }

    private function data(\App\Models\Module $module, string $language = 'fa', string $calendar = 'jalali'): array
    {
        $page = $this->page('p'.uniqid(), ['language' => $language]);

        return ModuleData::build($module, $page, $calendar);
    }

    public function test_only_published_records_of_the_page_language_and_the_modules_categories_appear(): void
    {
        $this->site();
        $news = $this->category('news')->id;
        $other = $this->category('other')->id;
        $this->record($news, 'fa-ok');
        $this->record($news, 'en-hidden', ['language' => 'en']);
        $this->record($news, 'draft-hidden', ['status' => 'draft']);
        $this->record($other, 'other-hidden');

        $data = $this->data($this->module(attrs: ['category' => $news]));

        $this->assertSame(['fa-ok'], array_column($data['records'], 'record_title'));
        $this->assertTrue($data['has_records']);
        $this->assertSame(1, $data['count']);
    }

    public function test_a_module_without_categories_shows_every_record_of_its_type_in_the_page_language(): void
    {
        $this->site();
        $this->record($this->category('news')->id, 'shown');
        $this->record($this->category('news')->id, 'english', ['language' => 'en']);
        Record::create(['type' => 'link', 'name' => 'link', 'title' => 'link', 'status' => 'published']);

        $this->assertSame(['shown'], array_column($this->data($this->module())['records'], 'record_title'));
        $this->assertSame(['link'], array_column($this->data($this->module(attrs: ['type_key' => 'link']))['records'], 'record_title'), 'a link module reads link records');
        $this->assertSame(['english'], array_column($this->data($this->module(), 'en')['records'], 'record_title'));
    }

    public function test_position_flags_limit_and_ordering(): void
    {
        $this->site();
        $c = $this->category()->id;
        foreach ([['a', '2026-01-01'], ['b', '2026-03-01'], ['c', '2026-02-01'], ['d', '2026-04-01']] as $i => [$t, $date]) {
            $this->record($c, $t, ['record_date' => $date, 'position' => $i]);
        }

        $byPosition = $this->data($this->module(attrs: ['category' => $c, 'record_limit' => 3]));
        $this->assertSame(['a', 'b', 'c'], array_column($byPosition['records'], 'record_title'));
        $this->assertSame([1, 2, 3], array_column($byPosition['records'], 'position'));
        $this->assertSame([0, 1, 2], array_column($byPosition['records'], 'index'));
        $this->assertSame([true, false, false], array_column($byPosition['records'], 'is_first'));
        $this->assertSame([false, false, true], array_column($byPosition['records'], 'is_last'));
        $this->assertSame([true, false, true], array_column($byPosition['records'], 'is_odd'));
        $this->assertSame([false, true, false], array_column($byPosition['records'], 'is_even'));

        $newest = $this->data($this->module(attrs: ['category' => $c, 'settings' => ['order' => 'date_desc']]));
        $this->assertSame(['d', 'b', 'c', 'a'], array_column($newest['records'], 'record_title'));

        $unknown = $this->data($this->module(attrs: ['category' => $c, 'settings' => ['order' => 'drop table']]));
        $this->assertSame(['a', 'b', 'c', 'd'], array_column($unknown['records'], 'record_title'), 'unknown order falls back to position');
    }

    public function test_keywords_are_listed_and_the_category_tree_is_given_as_parts_and_as_one_path(): void
    {
        $this->site();
        $c = $this->category()->id;
        $news = Category::create(['title' => 'اخبار', 'name' => 'news']);
        $latest = Category::create(['title' => 'آخرین اخبار', 'name' => 'latest', 'parent_id' => $news->id]);
        $urgent = Category::create(['title' => 'اخبار فوری', 'name' => 'urgent', 'parent_id' => $latest->id]);
        $r = $this->record($urgent->id, 'r');
        $r->syncKeywords(['door', 'window']);

        $rec = $this->data($this->module(attrs: ['category' => $urgent->id]))['records'][0];

        $this->assertEqualsCanonicalizing(['door', 'window'], $rec['keywords']);
        $cat = $rec['categories'][0];
        $this->assertSame('اخبار / آخرین اخبار / اخبار فوری', $cat['path']);
        $this->assertSame('news', $cat['root']['name']);
        $this->assertSame(['latest'], array_column($cat['branches'], 'name'));
        $this->assertSame('urgent', $cat['leaf']['name']);
    }

    public function test_a_module_shows_all_records_of_its_type_and_only_those_of_the_chosen_leaf_categories(): void
    {
        $this->site();
        $root = Category::create(['title' => 'News', 'name' => 'news']);
        $urgent = Category::create(['title' => 'Urgent', 'name' => 'urgent', 'parent_id' => $root->id]);
        $notices = Category::create(['title' => 'Notices', 'name' => 'notices', 'parent_id' => $root->id]);
        $top = Category::create(['title' => 'Top', 'name' => 'top', 'parent_id' => $root->id]);
        foreach (['urgent' => $urgent, 'notices' => $notices, 'top' => $top] as $title => $cat) {
            $this->record($cat->id, $title);
        }
        Record::create(['type' => 'news', 'name' => 'none', 'title' => 'none', 'status' => 'published']); // in no category
        Record::create(['type' => 'link', 'name' => 'link', 'title' => 'link', 'status' => 'published']); // another type: never shown by a news module

        $module = $this->module();
        $this->assertEqualsCanonicalizing(['urgent', 'notices', 'top', 'none'], array_column($this->data($module)['records'], 'record_title'), 'no category chosen = every record of the type');

        $module->syncCategories([$urgent->id, $notices->id]);
        $this->assertEqualsCanonicalizing(['urgent', 'notices'], array_column($this->data($module)['records'], 'record_title'));
    }

    public function test_branches_cannot_be_chosen_by_a_module_or_assigned_to_a_record(): void
    {
        $this->site();
        $root = Category::create(['title' => 'News', 'name' => 'news']);
        Category::create(['title' => 'Urgent', 'name' => 'urgent', 'parent_id' => $root->id]);

        $this->expectException(\InvalidArgumentException::class);
        $this->module()->syncCategories([$root->id]);
    }

    public function test_slug_comes_from_the_title_then_the_name_and_a_taken_slug_gets_the_id(): void
    {
        $this->site();
        $c = $this->category()->id;
        $a = $this->record($c, 'Big News', ['name' => 'x']);
        $b = $this->record($c, 'Big News', ['name' => 'y']);
        $byName = $this->record($c, 'z', ['title' => null, 'name' => 'Only Name']);

        $this->assertSame('big-news', $a->slug);
        $this->assertSame('big-news-'.$b->id, $b->fresh()->slug);
        $this->assertSame('only-name', $byName->slug);
        $this->assertSame($b->fresh()->slug, $b->revisions()->first()->data['slug'], 'history holds the final slug');
    }

    public function test_date_exists_only_when_the_module_shows_dates_and_has_both_calendars(): void
    {
        $this->site();
        $c = $this->category()->id;
        // 2026-03-20 21:00 UTC is already 2026-03-21 00:30 in Tehran: Nowruz 1405.
        $this->record($c, 'x', ['record_date' => '2026-03-20 21:00:00']);

        $off = $this->data($this->module(attrs: ['category' => $c, 'show_date' => false]));
        $this->assertArrayNotHasKey('date', $off['records'][0]);

        $on = $this->data($this->module(attrs: ['category' => $c, 'show_date' => true]));
        $date = $on['records'][0]['date'];
        $this->assertSame('2026-03-21', $date['gregorian']);
        $this->assertSame('1405/01/01', $date['jalali']);
        $this->assertSame('1405/01/01', $date['display']);
        $this->assertSame(['jalali_year' => 1405, 'jalali_month' => 1, 'jalali_day' => 1, 'jalali_month_name' => 'فروردین'], array_intersect_key($date, array_flip(['jalali_year', 'jalali_month', 'jalali_day', 'jalali_month_name'])));
        $this->assertSame([2026, 3, 21], [$date['year'], $date['month'], $date['day']]);

        $gregorian = $this->data($this->module(attrs: ['category' => $c, 'show_date' => true]), 'en', 'gregorian');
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
        $c = $this->category()->id;
        $this->record($c, '</script><img src=x onerror=alert(1)> & "q"');

        $data = $this->data($this->module(attrs: ['category' => $c]));

        $this->assertStringNotContainsString('<', $data['json']);
        $this->assertSame('</script><img src=x onerror=alert(1)> & "q"', json_decode($data['json'], true)['records'][0]['record_title']);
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

    public function test_link_is_ready_and_its_parts_are_separate_fields(): void
    {
        $this->site();
        $c = $this->category()->id;
        $this->record($c, 'Detail', ['name' => 'My post', 'url' => 'https://example.org/src', 'position' => 1]);
        $this->record($c, 'External', ['url' => 'https://example.org/src', 'link_mode' => 'external', 'position' => 2]);
        $this->record($c, 'Unsafe', ['url' => 'javascript:alert(1)', 'link_mode' => 'external', 'position' => 3]);

        $page = $this->page('news-page');
        $module = $this->module(attrs: ['category' => $c]);
        [$d, $e, $u] = ModuleData::build($module, $page, 'jalali')['records'];

        $this->assertSame(['My post', 'Detail', 'detail', 'fa', 'news-page', 'fa'], [$d['record_name'], $d['record_title'], $d['record_slug'], $d['record_lang'], $d['page_slug'], $d['page_lang']]);
        $this->assertSame("/fa/news-page/content/{$module->id}/detail", $d['link']); // each module owns its content page
        $this->assertSame("/fa/news-page/print/{$module->id}/detail", $d['print_url']);
        $this->assertNull($d['external_url']);               // detail mode: the source is not offered
        $this->assertFalse($d['link_is_external']);
        $this->assertSame('https://example.org/src', $e['link']);
        $this->assertSame('https://example.org/src', $e['external_url']);
        $this->assertTrue($e['link_is_external']);
        $this->assertNull($u['external_url']);               // javascript: is dropped
        $this->assertSame("/fa/news-page/content/{$module->id}/unsafe", $u['link']);
    }

    public function test_the_jalali_day_is_stored_beside_the_gregorian_instant_and_follows_it(): void
    {
        $this->site();
        $r = $this->record($this->category()->id, 'x', ['record_date' => '2026-03-20 21:00:00']); // Tehran: 21 March 2026 = 1 Farvardin 1405

        $this->assertSame('1405/01/01', $r->fresh()->record_date_jalali);

        $r->update(['record_date' => '2026-03-21 21:00:00']);
        $this->assertSame('1405/01/02', $r->fresh()->record_date_jalali);
        $this->assertNotNull($this->record($this->category('other')->id, 'now')->record_date_jalali, 'a record without a date gets today');
    }
}
