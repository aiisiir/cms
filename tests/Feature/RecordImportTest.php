<?php

namespace Tests\Feature;

use App\Models\{MediaAsset, Page, Record};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesSite;
use Tests\TestCase;
use ZipArchive;

/** Quick record entry: JSON (+ zip) into a module, all-or-nothing, names must match. */
class RecordImportTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    private $module;

    private Page $page;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('cms.media.disk'));
        $this->site();
        $this->actingAs($this->user('superadmin'));
        $this->module = $this->module('News');
        $this->page = $this->page('home', ['language' => 'fa']);
    }

    private function png(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    }

    private function zip(array $files): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'z').'.zip';
        $z = new ZipArchive;
        $z->open($path, ZipArchive::CREATE);
        foreach ($files as $name => $bytes) {
            $z->addFromString($name, $bytes);
        }
        $z->close();

        return new UploadedFile($path, 'files.zip', 'application/zip', null, true);
    }

    private function send(array $json, ?UploadedFile $zip = null)
    {
        return $this->postJson('/admin/modules/'.$this->module->id.'/import', ['page_id' => $this->page->id, 'json' => json_encode($json), 'zip' => $zip]);
    }

    public function test_records_and_their_files_are_created_in_the_page_language(): void
    {
        $this->send(['records' => [
            ['title' => 'One', 'name' => 'one', 'date' => '2026-12-26T10:30', 'keywords' => ['a', 'b'], 'images' => ['cover.png'], 'featured' => 'cover.png'],
            ['name' => 'Two', 'status' => 'draft'],
        ]], $this->zip(['cover.png' => $this->png()]))->assertOk()->assertJson(['message' => '2 رکورد ساخته شد.', 'warnings' => []]);

        $one = Record::where('name', 'one')->firstOrFail();
        $this->assertSame(['fa', 'news', 'published'], [$one->language, $one->type, $one->status->value]);
        $this->assertSame(['a', 'b'], $one->keywords()->pluck('word')->sort()->values()->all());
        $this->assertSame(1, $one->attachments()->count());
        $this->assertTrue((bool) $one->attachments()->first()->pivot->is_featured);
        $this->assertSame('draft', Record::where('name', 'Two')->firstOrFail()->status->value);
        $this->assertSame(1, MediaAsset::count());
    }

    public function test_one_bad_record_creates_nothing_and_every_error_is_listed(): void
    {
        $this->send(['records' => [['name' => 'ok'], ['title' => 'x', 'color' => 'red'], ['name' => 'z', 'date' => '26/12/2026']]])
            ->assertStatus(422)->assertJsonCount(2, 'errors');
        $this->assertSame(0, Record::count());
    }

    public function test_a_missing_file_only_warns_and_an_extra_file_is_dropped_with_a_warning(): void
    {
        $r = ['records' => [['name' => 'a', 'images' => ['one.png', 'gone.png'], 'featured' => 'gone.png']]];
        $res = $this->send($r)->assertOk(); // no zip at all: the record is made without its files
        $this->assertStringContainsString('one.png', implode(' ', $res->json('warnings')));
        $this->assertSame(0, Record::firstOrFail()->attachments()->count());

        $res = $this->send(['records' => [['name' => 'b', 'images' => ['one.png']]]], $this->zip(['one.png' => $this->png(), 'extra.png' => $this->png()]))->assertOk();
        $this->assertStringContainsString('extra.png', implode(' ', $res->json('warnings')));
        $this->assertSame(1, MediaAsset::count()); // the extra file was not stored
    }

    public function test_a_folder_inside_the_zip_is_refused(): void
    {
        $this->send(['records' => [['name' => 'a', 'images' => ['one.png']]]], $this->zip(['dir/one.png' => $this->png()]))->assertStatus(422);
        $this->assertSame([0, 0], [Record::count(), MediaAsset::count()]);
    }

    public function test_a_fake_image_is_refused_and_nothing_stays_behind(): void
    {
        // the first record and its good file are already written when the second one fails: everything must go
        $this->send(['records' => [['name' => 'a', 'images' => ['ok.png']], ['name' => 'b', 'images' => ['x.png']]]], $this->zip(['ok.png' => $this->png(), 'x.png' => '<?php echo 1;']))->assertStatus(422);
        $this->assertSame([0, 0], [Record::count(), MediaAsset::count()]);
        $this->assertSame([], Storage::disk(config('cms.media.disk'))->allFiles());
    }

    public function test_urls_are_checked_and_a_link_module_needs_one(): void
    {
        $this->send(['records' => [['name' => 'a', 'url' => 'javascript:alert(1)']]])->assertStatus(422);
        $link = $this->module('Links', ['type_key' => 'link', 'view_id' => $this->typeView('link')->id]);
        $this->postJson('/admin/modules/'.$link->id.'/import', ['page_id' => $this->page->id, 'json' => json_encode(['records' => [['name' => 'x']]])])->assertStatus(422);
        $this->postJson('/admin/modules/'.$link->id.'/import', ['page_id' => $this->page->id, 'json' => json_encode(['records' => [['name' => 'x', 'url' => 'https://example.com']]])])->assertOk();
        $this->assertSame('external', Record::where('name', 'x')->firstOrFail()->link_mode);
    }

    public function test_the_layout_screen_has_the_button_and_a_sample_that_passes_its_own_rules(): void
    {
        $this->place($this->page, $this->module, 'hero');
        $this->get('/admin/pages/'.$this->page->id.'/layout')->assertOk()->assertSee('adm-import-', false)->assertSee('data-copy=', false);

        $sample = \App\Services\RecordImporter::sample('news');
        $this->assertSame(['records'], array_keys($sample));
        $names = array_values(array_unique(array_merge(...array_map(fn ($r) => [...($r['images'] ?? []), ...($r['files'] ?? [])], $sample['records']))));
        $zip = $this->zip(array_map(fn ($n) => str_ends_with($n, '.pdf') ? "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n" : $this->png(), array_combine($names, $names)));
        $this->send($sample, $zip)->assertOk()->assertJson(['message' => '3 رکورد ساخته شد.']);
    }
}
