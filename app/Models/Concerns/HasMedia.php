<?php

namespace App\Models\Concerns;

use App\Models\MediaAsset;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Files attached to a content item, in the owner's order, one of them optionally featured (table media_attachments). */
trait HasMedia
{
    use Cleanup;

    public static function bootHasMedia(): void
    {
        // Polymorphic rows have no foreign key to cascade.
        static::onGone(fn ($m) => $m->attachments()->detach());
    }

    public function attachments(): MorphToMany
    {
        return $this->morphToMany(MediaAsset::class, 'subject', 'media_attachments', relatedPivotKey: 'media_id')->withPivot('position', 'is_featured')->orderByPivot('position');
    }

    /** Replaces the attachments with these file ids, in this order. $featuredId (one of them, an image) is the featured image. */
    public function syncAttachments(array $mediaIds, ?int $featuredId = null): void
    {
        $mediaIds = array_values(array_unique($mediaIds));
        if ($featuredId !== null && ! in_array($featuredId, $mediaIds, true)) {
            throw new InvalidArgumentException('The featured file must be one of the attachments.');
        }
        if ($featuredId !== null && MediaAsset::query()->whereKey($featuredId)->where('kind', '!=', 'image')->exists()) {
            throw new InvalidArgumentException('Only an image can be featured.');
        }

        DB::transaction(fn () => $this->attachments()->sync(collect($mediaIds)->mapWithKeys(fn ($id, $i) => [$id => ['position' => $i, 'is_featured' => $id === $featuredId]])->all()));
    }
}
