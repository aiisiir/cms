<?php

namespace App\Models\Concerns;

use App\Support\Audit;

/** Logs created/updated/deleted to audit_events (changed field names only, never values). */
trait Audited
{
    public static function bootAudited(): void
    {
        static::created(fn ($m) => Audit::log($m->getMorphClass().'.created', $m));
        static::updated(function ($m): void {
            $keys = array_values(array_diff(array_keys($m->getChanges()), ['updated_at', 'updated_by', 'password', 'remember_token', 'totp_secret']));
            if ($keys !== []) {
                Audit::log($m->getMorphClass().'.updated', $m, ['changed' => $keys]);
            }
        });
        static::deleted(fn ($m) => Audit::log($m->getMorphClass().'.deleted', $m));
    }
}
