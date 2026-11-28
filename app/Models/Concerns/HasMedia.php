<?php

namespace App\Models\Concerns;

use App\Models\MediaAsset;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/** Files attached to a content item, in the owner's order (table media_attachments). */
trait HasMedia
{
    public static function bootHasMedia(): void
    {
        // Polymorphic rows have no foreign key to cascade.
        static::deleted(fn ($m) => $m->attachments()->detach());
    }

    public function attachments(): MorphToMany
    {
        return $this->morphToMany(MediaAsset::class, 'subject', 'media_attachments', relatedPivotKey: 'media_id')->withPivot('position')->orderByPivot('position');
    }

    /** Replaces the attachments with these file ids, in this order. */
    public function syncAttachments(array $mediaIds): void
    {
        $this->attachments()->sync(collect(array_values($mediaIds))->mapWithKeys(fn ($id, $i) => [$id => ['position' => $i]])->all());
    }
}
