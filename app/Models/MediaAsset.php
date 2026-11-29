<?php

namespace App\Models;

use App\Models\Concerns\{Audited, BelongsToSite, Taxonomy, TrashesAtomically};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\{DB, Storage};

/** An uploaded file. Created only through App\Services\MediaStore (which validates it). */
class MediaAsset extends Model
{
    use Audited, BelongsToSite, Taxonomy, TrashesAtomically;

    protected $fillable = ['site_id', 'language', 'kind', 'path', 'original_name', 'mime', 'size', 'width', 'height', 'duration', 'title', 'name', 'alt', 'summary', 'created_by', 'updated_by'];

    protected static function booted(): void
    {
        // A file that content still uses never goes to the trash by accident; see deleteEverywhere().
        static::deleting(function (self $m): void {
            $attached = $m->usages();
            $embedded = $m->embeddedIn();
            if ($attached->isNotEmpty() || $embedded->isNotEmpty()) {
                throw new \DomainException('This file is still used: '.$attached->merge($embedded)->map(fn ($r) => $r->title ?: $r->name)->implode(', '));
            }
        });

        // Only the final purge removes the file and its resized copies (a trashed file can still be restored).
        // shortcut: files are removed inside the transaction, so a later failure would not bring them back; the purge retries daily.
        static::onGone(function (self $m): void {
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

    /** Records and pages whose written content links this file (/media/{id}/...). Attachments cannot be stripped from HTML, so these block deletion. */
    public function embeddedIn(): \Illuminate\Support\Collection
    {
        $like = "%/media/{$this->id}/%";

        return Record::withTrashed()->where('content', 'like', $like)->limit(50)->get()->merge(Page::withTrashed()->where('content', 'like', $like)->limit(50)->get());
    }

    /** The deliberate way to trash a file that records have attached: they are all detached (trashed ones too) in the same transaction. Embedded links still block. */
    public function deleteEverywhere(): void
    {
        DB::transaction(function (): void {
            DB::table('media_attachments')->where('media_id', $this->id)->delete();
            $this->delete();
        });
    }

    /** Called when an item is purged: this file goes with it unless something else still uses it. */
    public function purgeIfUnused(): void
    {
        if ($this->usageCount() === 0 && $this->embeddedIn()->isEmpty()) {
            $this->forceDelete();
        }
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
