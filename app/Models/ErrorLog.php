<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One logged server error, found by its reference code (see App\Support\Diag). Read by the super admin only. */
class ErrorLog extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['context' => 'array', 'created_at' => 'datetime'];
    }
}
