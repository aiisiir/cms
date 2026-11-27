<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Append-only audit row. Written through App\Support\Audit::log() / the Audited trait; never updated. */
class AuditEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'action', 'subject_type', 'subject_id', 'meta', 'ip'];

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }
}
