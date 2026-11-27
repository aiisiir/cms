<?php

namespace App\Models;

use App\Auth\Permission;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Panel account. Permissions come only from its role; inactive users have none, even a super admin. */
class User extends Authenticatable
{
    use Audited;

    protected $fillable = ['name', 'email', 'password', 'role_id', 'is_active'];

    protected $hidden = ['password', 'remember_token', 'totp_secret'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'is_active' => 'boolean', 'last_login_at' => 'datetime', 'totp_secret' => 'encrypted'];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->is_active && $this->role->isSuperAdmin();
    }

    public function hasPermission(Permission|string $permission): bool
    {
        if (! $this->is_active) {
            return false;
        }
        $key = $permission instanceof Permission ? $permission->value : $permission;

        return $this->role->isSuperAdmin() || $this->role->permissions->contains('permission', $key);
    }
}
