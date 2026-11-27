<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pivot row: one permission key granted to a role. Keys are defined by App\Auth\Permission. */
class RolePermission extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $fillable = ['role_id', 'permission'];
}
