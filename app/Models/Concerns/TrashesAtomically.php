<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * Soft deletes (the trash) whose final purge is ONE transaction: the row, its audit event and the
 * cleanup of history/pivots (Cleanup) commit or roll back together. Use instead of plain SoftDeletes.
 */
trait TrashesAtomically
{
    use SoftDeletes {
        forceDelete as private baseForceDelete;
    }

    public function forceDelete()
    {
        return DB::transaction(fn () => $this->baseForceDelete());
    }
}
