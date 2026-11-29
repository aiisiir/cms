<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Full JSON snapshot of a revisable item (page, record, ...). See Revisable; `diff()` compares two versions. */
class Revision extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        // History is append-only: a version is never edited or removed one by one. (When the item itself is deleted,
        // Revisable purges its history with a single query, which does not go through model events.)
        static::updating(fn () => throw new \LogicException('Revisions cannot be edited.'));
        static::deleting(fn () => throw new \LogicException('Revisions cannot be deleted one by one.'));
    }

    public function creator(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected $fillable = ['subject_type', 'subject_id', 'version_no', 'data', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    /** @return array<string, array{0: mixed, 1: mixed}> field => [this, other] for fields that differ */
    public function diff(self $other): array
    {
        $out = [];
        foreach (array_unique([...array_keys($this->data), ...array_keys($other->data)]) as $field) {
            if (($this->data[$field] ?? null) !== ($other->data[$field] ?? null)) {
                $out[$field] = [$this->data[$field] ?? null, $other->data[$field] ?? null];
            }
        }

        return $out;
    }
}
