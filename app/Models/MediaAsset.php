<?php

namespace App\Models;

use App\Models\Concerns\{Audited, BelongsToSite, Taxonomy};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\{DB, Storage};

/** An uploaded file. Created only through App\Services\MediaStore (which validates it). */
class MediaAsset extends Model
{
    use Audited, BelongsToSite, Taxonomy;

    protected $fillable = ['site_id', 'language', 'kind', 'path', 'original_name', 'mime', 'size', 'width', 'height', 'duration', 'title', 'name', 'alt', 'summary', 'created_by', 'updated_by'];

    protected static function booted(): void
    {
        // A file that content still uses is never deleted by accident; see deleteEverywhere().
        static::deleting(function (self $m): void {
            if (($used = $m->usageCount()) > 0) {
                throw new \DomainException("This file is attached to {$used} item(s): ".$m->usages()->map(fn ($r) => $r->title ?: $r->name)->implode(', ').'. Detach it first or use deleteEverywhere().');
            }
        });

        // The row is the source of truth; the file and its resized copies go with it.
        static::deleted(function (self $m): void {
            $disk = Storage::disk(config('cms.media.disk'));
            $disk->delete($m->path);
            $disk->delete($disk->files('media-cache/'.$m->id));
        });
    }

    public function usageCount(): int
    {
        return DB::table('media_attachments')->where('media_id', $this->id)->count();
    }

    /** The records this file is attached to (trashed ones included: they still hold it). Max 50 shown. */
    public function usages(): \Illuminate\Support\Collection
    {
        $ids = DB::table('media_attachments')->where('media_id', $this->id)->where('subject_type', 'record')->limit(50)->pluck('subject_id');

        return Record::withTrashed()->whereKey($ids)->get();
    }

    /** The deliberate way to delete a used file: its attachments are removed in the same transaction. */
    public function deleteEverywhere(): void
    {
        DB::transaction(function (): void {
            DB::table('media_attachments')->where('media_id', $this->id)->delete();
            $this->delete();
        });
    }

    /** File extension, e.g. mp4. */
    public function format(): string
    {
        return pathinfo($this->path, PATHINFO_EXTENSION);
    }

    /** Address through the controller; add ?w=300&h=200 for a resized copy (images only). Works with any disk. */
    public function controllerUrl(): string
    {
        return '/media/'.$this->id.'/'.rawurlencode(basename($this->path));
    }

    /** The file's own address, served by the web server; null unless the media disk is the public one. */
    public function fileUrl(): ?string
    {
        return config('cms.media.disk') === 'public' ? Storage::disk('public')->url($this->path) : null;
    }

    /** What a view should use: follows config cms.media.delivery. */
    public function url(): string
    {
        return config('cms.media.delivery') === 'file' ? ($this->fileUrl() ?? $this->controllerUrl()) : $this->controllerUrl();
    }
}
