<?php

namespace App\Models\Concerns;

use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * Audit trail + atomic writes for a model.
 *
 * Every save/delete runs inside ONE database transaction that also contains the model events
 * (created/updated/deleted) fired by this and other traits (e.g. Revisable's snapshot). So the row,
 * its audit event and its revision either all commit or all roll back (Atomicity/Consistency).
 *
 * Only changed field NAMES are logged, never values (no passwords, no rich text in the log).
 * Models that use Revisable must also use this trait: it provides the surrounding transaction.
 */
trait Audited
{
    public static function bootAudited(): void
    {
        static::created(fn ($m) => Audit::log($m->getMorphClass().'.created', $m));

        static::updated(function ($m): void {
            $changed = array_values(array_diff(array_keys($m->getChanges()), ['updated_at', 'updated_by', 'password', 'remember_token', 'totp_secret']));
            if ($changed !== []) {
                Audit::log($m->getMorphClass().'.updated', $m, ['changed' => $changed]);
            }
        });

        static::deleted(fn ($m) => Audit::log($m->getMorphClass().'.deleted', $m));
    }

    /** Row write + all created/updated hooks in one transaction (nested calls become savepoints). */
    public function save(array $options = []): bool
    {
        return DB::transaction(fn () => parent::save($options));
    }

    /** Row delete + deleted hooks (audit, orphan cleanup) in one transaction. */
    public function delete()
    {
        return DB::transaction(fn () => parent::delete());
    }

    /** Soft-deleting models: the final purge is also one transaction. */
    public function forceDelete()
    {
        return DB::transaction(fn () => parent::forceDelete());
    }
}
