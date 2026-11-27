<?php

namespace App\Models\Concerns;

use App\Models\Revision;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

/** Every meaningful save stores a full snapshot; restoring writes it back as a NEW version. */
trait Revisable
{
    public static function bootRevisable(): void
    {
        static::created(fn ($m) => $m->snapshot());
        static::updated(function ($m): void {
            // Moving a node or touching timestamps is not a content change.
            if (array_diff(array_keys($m->getChanges()), ['updated_at', 'updated_by', 'position', 'parent_id']) !== []) {
                $m->snapshot();
            }
        });
    }

    public function revisions(): MorphMany
    {
        return $this->morphMany(Revision::class, 'subject')->orderByDesc('version_no');
    }

    public function snapshot(?string $note = null): Revision
    {
        $data = Arr::except($this->attributesToArray(), ['id', 'site_id', 'created_at', 'updated_at', 'created_by', 'updated_by', 'position', 'parent_id']);

        return Revision::create([
            'subject_type' => $this->getMorphClass(),
            'subject_id' => $this->getKey(),
            'version_no' => (int) $this->revisions()->reorder()->max('version_no') + 1,
            'data' => $data,
            'note' => $note,
            'created_by' => Auth::id(),
        ]);
    }

    public function restoreRevision(int $versionNo): void
    {
        $revision = $this->revisions()->reorder()->where('version_no', $versionNo)->firstOrFail();
        $this->forceFill($revision->data)->save();
    }
}
