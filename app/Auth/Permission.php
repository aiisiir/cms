<?php

namespace App\Auth;

/** Permission keys live in code. Roles (database) only choose among them. */
enum Permission: string
{
    case Pages = 'pages.manage';
    case Records = 'records.manage';
    case Categories = 'categories.manage';
    case Media = 'media.manage';
    case Users = 'users.manage';
    case Audit = 'audit.view';
    case Settings = 'settings.manage';
    // Code-writing and role-defining power: super admin only, never assignable to a role.
    case Roles = 'roles.manage';
    case Templates = 'templates.manage';
    case Modules = 'modules.manage';
    case Views = 'views.manage';
    case Diagnostics = 'diagnostics.view'; // error log with reference codes

    public function superAdminOnly(): bool
    {
        return in_array($this, [self::Roles, self::Templates, self::Views, self::Diagnostics], true);
    }

    /** @return list<string> keys a role may be granted */
    public static function assignable(): array
    {
        return array_values(array_map(fn (self $p) => $p->value, array_filter(self::cases(), fn (self $p) => ! $p->superAdminOnly())));
    }
}
