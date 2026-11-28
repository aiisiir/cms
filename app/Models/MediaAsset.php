<?php

namespace App\Models;

use App\Models\Concerns\{Audited, BelongsToSite, Taxonomy};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** An uploaded file. Created only through App\Services\MediaStore (which validates it). */
class MediaAsset extends Model
{
    use Audited, BelongsToSite, Taxonomy;

    protected $fillable = ['site_id', 'language', 'kind', 'path', 'original_name', 'mime', 'size', 'width', 'height', 'title', 'name', 'alt', 'summary', 'created_by', 'updated_by'];

    protected static function booted(): void
    {
        // The row is the source of truth; the file and its resized copies go with it.
        static::deleted(function (self $m): void {
            $disk = Storage::disk(config('cms.media.disk'));
            $disk->delete($m->path);
            $disk->delete($disk->files('media-cache/'.$m->id));
        });
    }

    /** Public address of the original; add ?w=300&h=200 for a resized copy (images only). */
    public function url(): string
    {
        return '/media/'.$this->id.'/'.rawurlencode(basename($this->path));
    }
}
