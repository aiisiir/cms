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
            UploadedFile::fake()->createWithContent('photo.jpg', '<?php echo 1;'),
            UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->createWithContent('page.png', '<html><script>alert(1)</script></html>'),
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

    public function test_deleting_an_asset_removes_file_copies_and_attachments(): void
    {
        $asset = MediaStore::store(UploadedFile::fake()->image('a.png', 400, 300));
        $record = Record::create(['collection_id' => $this->collection()->id, 'name' => 'n']);
        $record->syncAttachments([$asset->id]);
        $this->get($asset->url().'?w=100');

        $asset->delete();

        Storage::disk(config('cms.media.disk'))->assertMissing($asset->path);
        $this->assertSame([], Storage::disk(config('cms.media.disk'))->files('media-cache/'.$asset->id));
        $this->assertSame(0, $record->attachments()->count());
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
}
