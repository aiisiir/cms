<?php

namespace App\Models;

use App\Auth\Permission;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** A named set of permission keys. The `superadmin` role (is_system) holds every permission implicitly. */
class Role extends Model
{
    use Audited;

    public const SUPER_ADMIN = 'superadmin';

    protected $fillable = ['name', 'key', 'is_system'];

    protected function casts(): array
    {
        return ['is_system' => 'boolean'];
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(RolePermission::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->key === self::SUPER_ADMIN;
    }

    /**
     * Makes the role hold exactly $permissions (revokes the rest), atomically: a failure half-way
     * can never leave a role with a partial permission set.
     *
     * @param  list<string>  $permissions  only assignable keys; code-writing powers stay with the super admin
     */
    public function syncPermissions(array $permissions): void
    {
        $permissions = array_values(array_unique($permissions));
        if (array_diff($permissions, Permission::assignable()) !== []) {
            throw new InvalidArgumentException('Unknown or super-admin-only permission.');
        }
        DB::transaction(function () use ($permissions): void {
            $this->permissions()->whereNotIn('permission', $permissions)->delete();
            foreach ($permissions as $permission) {
                $this->permissions()->firstOrCreate(['permission' => $permission]);
            }
        });
        $this->unsetRelation('permissions');
    }
}
