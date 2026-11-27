<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Full JSON snapshot of a revisable item (page, record, ...). See Revisable; `diff()` compares two versions. */
class Revision extends Model
{
    public const UPDATED_AT = null;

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
