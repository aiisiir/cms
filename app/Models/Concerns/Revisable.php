<?php

namespace App\Models\Concerns;

use App\Models\Revision;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

/**
 * Version history for a model (table `revisions`, decision D4).
 *
 * - Every content change stores a full snapshot; moving a node or touching timestamps does not.
 * - Restoring writes an old snapshot back as a NEW version, so history is never rewritten.
 * - Snapshots leave out structure/linking columns (tree position, translation group, ownership):
 *   restoring old content must not undo a later move or break hreflang symmetry.
 *
 * Requires the Audited trait on the same model: it wraps save() in the transaction that makes the
 * snapshot and the change atomic. Version numbers are assigned while the subject row is locked by
 * that very UPDATE, and the unique key (subject, version_no) rejects any remaining duplicate.
 */
trait Revisable
{
    use Cleanup;

    /** Columns that are not content: excluded from snapshots and from the "did content change" test. */
    private const REVISION_EXCLUDED = ['id', 'site_id', 'created_at', 'updated_at', 'created_by', 'updated_by', 'position', 'parent_id', 'translation_group_id', 'is_home'];

    public static function bootRevisable(): void
    {
        static::created(fn ($m) => $m->snapshot());

        static::updated(function ($m): void {
            if (array_diff(array_keys($m->getChanges()), self::REVISION_EXCLUDED) !== []) {
                $m->snapshot();
            }
        });

        // Hard delete purges the history too (polymorphic rows have no foreign key to cascade).
        static::onGone(fn ($m) => $m->revisions()->reorder()->delete());
    }

    public function revisions(): MorphMany
    {
        return $this->morphMany(Revision::class, 'subject')->orderByDesc('version_no');
    }

    /** Set only while restoreRevision() saves, so the version it creates says where it came from. */
    private ?string $pendingRevisionNote = null;

    public function snapshot(?string $note = null): Revision
    {
        $note ??= $this->pendingRevisionNote;
        return Revision::create([
            'subject_type' => $this->getMorphClass(),
            'subject_id' => $this->getKey(),
            'version_no' => (int) $this->revisions()->reorder()->max('version_no') + 1,
            'data' => Arr::except($this->attributesToArray(), self::REVISION_EXCLUDED),
            'note' => $note,
            'created_by' => Auth::id(),
        ]);
    }

    /** Writes version $versionNo back; the save itself creates the new version (and audit event). */
    public function restoreRevision(int $versionNo): void
    {
        $revision = $this->revisions()->reorder()->where('version_no', $versionNo)->firstOrFail();
        $this->pendingRevisionNote = "restored from version {$versionNo}";
        try {
            $this->forceFill($revision->data)->save();
        } finally {
            $this->pendingRevisionNote = null;
        }
    }
}
