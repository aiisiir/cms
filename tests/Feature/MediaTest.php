<?php

namespace Tests\Feature;

use App\Models\{MediaAsset, Record};
use App\Rendering\ModuleData;
use App\Services\MediaStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** M3: safe upload, on-the-fly resizing, attachments in the view data. Needs the GD extension. */
class MediaTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('cms.media.disk'));
        $this->site();
    }

    /** A real upload: its type is detected from the content (fake files take it from the name, which proves nothing). */
    private function real(string $name, string $content): UploadedFile
    {
        file_put_contents($path = tempnam(sys_get_temp_dir(), 'up'), $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    public function test_an_image_is_stored_under_a_random_name_with_its_real_type_and_size(): void
    {
        $asset = MediaStore::store(UploadedFile::fake()->image('../../evil name.png', 300, 200), ['alt' => 'x']);

        $this->assertSame(['image', 'image/png', 300, 200, 'fa'], [$asset->kind, $asset->mime, $asset->width, $asset->height, $asset->language]);
        $this->assertMatchesRegularExpression('~^media/\d{4}/\d{2}/[A-Za-z0-9]{40}\.png$~', $asset->path);
        $this->assertSame('evil name.png', $asset->original_name);
        Storage::disk(config('cms.media.disk'))->assertExists($asset->path);
    }

    public function test_content_decides_the_type_not_the_name(): void
    {
        foreach ([
            $this->real('photo.jpg', '<?php echo 1;'),
            $this->real('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            $this->real('page.png', '<html><script>alert(1)</script></html>'),
        ] as $file) {
            try {
                MediaStore::store($file);
                $this->fail($file->getClientOriginalName().' was accepted');
            } catch (InvalidArgumentException) {
            }
        }
        $this->assertSame(0, MediaAsset::count());
    }

    public function test_the_size_limit_is_enforced(): void
    {
        config(['cms.media.max_kb' => 1]);
        $this->expectException(InvalidArgumentException::class);
        MediaStore::store(UploadedFile::fake()->image('big.jpg', 600, 600)->size(5));
    }

    public function test_files_are_served_with_their_detected_type_and_resized_on_demand_without_upscaling(): void
    {
        $asset = MediaStore::store(UploadedFile::fake()->image('a.png', 400, 300));
        $disk = Storage::disk(config('cms.media.disk'));

        $this->get($asset->url())->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->get($asset->url().'?w=120')->assertOk();
        [$w, $h] = getimagesizefromstring($disk->get("media-cache/{$asset->id}/150x0.png"));
        $this->assertSame([150, 113], [$w, $h]); // rounded up to a 50 step, ratio kept

        $this->get($asset->url().'?w=9999&h=100')->assertOk();
        [$w, $h] = getimagesizefromstring($disk->get("media-cache/{$asset->id}/400x100.png"));
        $this->assertSame([400, 100], [$w, $h]); // capped at the original width, cover-cropped
    }

    public function test_deleting_everywhere_trashes_the_file_and_the_purge_removes_file_and_copies(): void
    {
        $asset = MediaStore::store(UploadedFile::fake()->image('a.png', 400, 300));
        $record = Record::create(['collection_id' => $this->collection()->id, 'name' => 'n']);
        $record->syncAttachments([$asset->id]);
        $this->get($asset->url().'?w=100');

        $asset->deleteEverywhere();

        $this->assertSame(0, $record->attachments()->count());
        $this->assertNotNull(MediaAsset::onlyTrashed()->find($asset->id));
        Storage::disk(config('cms.media.disk'))->assertExists($asset->path); // restorable until purged

        $asset->forceDelete();

        Storage::disk(config('cms.media.disk'))->assertMissing($asset->path);
        $this->assertSame([], Storage::disk(config('cms.media.disk'))->files('media-cache/'.$asset->id));
    }

    public function test_attachments_reach_the_view_grouped_by_kind_in_the_chosen_order(): void
    {
        $a = MediaStore::store(UploadedFile::fake()->image('a.png', 10, 10), ['title' => 'A', 'alt' => 'alt a']);
        $b = MediaStore::store(UploadedFile::fake()->image('b.png', 10, 10), ['title' => 'B']);
        $pdf = MediaStore::store(UploadedFile::fake()->createWithContent('d.pdf', "%PDF-1.4\n%%EOF\n"));
        $record = Record::create(['collection_id' => $this->collection()->id, 'name' => 'n', 'status' => 'published']);
        $record->syncAttachments([$b->id, $pdf->id, $a->id]);

        $att = ModuleData::build($this->module(attrs: ['collection_id' => $record->collection_id]), $this->page('p'), 'jalali')['records'][0]['attachments'];

        $this->assertSame(['B', 'A'], array_column($att['images'], 'title'));
        $this->assertSame('alt a', $att['images'][1]['alt']);
        $this->assertSame([true, true, false, false], [$att['has_images'], $att['has_files'], $att['has_videos'], $att['has_audios']]);
        $this->assertSame($a->url(), $att['images'][1]['url']);
    }

    public function test_a_used_file_cannot_be_deleted_by_accident_but_a_free_one_can(): void
    {
        $used = MediaStore::store(UploadedFile::fake()->image('a.png', 10, 10));
        $free = MediaStore::store(UploadedFile::fake()->image('b.png', 10, 10));
        Record::create(['collection_id' => $this->collection()->id, 'name' => 'n'])->syncAttachments([$used->id]);

        $free->delete();
        $this->assertSame(1, MediaAsset::count());

        try {
            $used->delete();
            $this->fail('a used file was deleted');
        } catch (\DomainException) {
        }
        Storage::disk(config('cms.media.disk'))->assertExists($used->path);
        $this->assertSame(1, $used->usageCount());
    }

    public function test_purging_a_record_purges_its_files_unless_another_record_or_text_still_uses_them(): void
    {
        $own = MediaStore::store(UploadedFile::fake()->image('own.png', 10, 10));
        $shared = MediaStore::store(UploadedFile::fake()->image('shared.png', 10, 10));
        $linked = MediaStore::store(UploadedFile::fake()->image('linked.png', 10, 10));
        $c = $this->collection()->id;
        $a = Record::create(['collection_id' => $c, 'name' => 'a']);
        $a->syncAttachments([$own->id, $shared->id, $linked->id]);
        Record::create(['collection_id' => $c, 'name' => 'b'])->syncAttachments([$shared->id]);
        $this->page('p')->update(['content' => '<p><img src="/media/'.$linked->id.'/x.png"></p>']);

        $a->delete();
        $this->assertNotNull(MediaAsset::find($own->id), 'the trashed record still holds its files, so it can be restored whole');

        $a->forceDelete();

        $this->assertNull(MediaAsset::withTrashed()->find($own->id));
        Storage::disk(config('cms.media.disk'))->assertMissing($own->path);
        $this->assertNotNull(MediaAsset::find($shared->id));
        $this->assertNotNull(MediaAsset::find($linked->id));
    }

    public function test_the_featured_image_is_chosen_explicitly_and_must_be_an_attached_image(): void
    {
        $a = MediaStore::store(UploadedFile::fake()->image('a.png', 10, 10));
        $b = MediaStore::store(UploadedFile::fake()->image('b.png', 10, 10));
        $pdf = MediaStore::store(UploadedFile::fake()->createWithContent('d.pdf', "%PDF-1.4\n%%EOF\n"));
        $record = Record::create(['collection_id' => $this->collection()->id, 'name' => 'n', 'status' => 'published']);

        $record->syncAttachments([$a->id, $b->id], featuredId: $b->id);
        $att = ModuleData::build($this->module(attrs: ['collection_id' => $record->collection_id]), $this->page('p'), 'jalali')['records'][0]['attachments'];
        $this->assertSame($b->id, $att['featured']['id']);
        $this->assertTrue($att['has_featured']);
        $this->assertSame('10x10', $att['featured']['dimension']);
        $this->assertSame(['png', 'image'], [$att['featured']['format'], $att['featured']['type']]);

        $record->syncAttachments([$a->id]); // no featured: the first image is NOT promoted
        $this->assertFalse(ModuleData::build($this->module(attrs: ['collection_id' => $record->collection_id]), $this->page('q'), 'jalali')['records'][0]['attachments']['has_featured']);

        foreach ([[[$a->id], $b->id], [[$pdf->id], $pdf->id]] as [$ids, $featured]) {
            try {
                $record->syncAttachments($ids, $featured);
                $this->fail('invalid featured file accepted');
            } catch (InvalidArgumentException) {
            }
        }
    }

    public function test_office_files_are_accepted_by_extension_only_when_the_container_matches_and_dangerous_formats_stay_out(): void
    {
        $zip = "PK\x03\x04\x14\x00\x00\x00\x00\x00".str_repeat("\0", 64);
        $docx = MediaStore::store($this->real('Report.docx', $zip));
        $this->assertSame(['file', 'docx', 'Report'], [$docx->kind, $docx->format(), $docx->name]);

        foreach ([
            $this->real('x.docx', 'just text, not an Office file'),
            $this->real('x.zip', $zip),
            $this->real('x.xml', '<?xml version="1.0"?><a/>'),
            $this->real('x.srt', "1\n00:00:01,000 --> 00:00:02,000\nhi\n"),
        ] as $file) {
            try {
                MediaStore::store($file);
                $this->fail($file->getClientOriginalName().' was accepted');
            } catch (InvalidArgumentException) {
            }
        }
    }
}
