<?php

declare(strict_types=1);

namespace App\Support\Permissions;

class RolePermissionMap
{
    /** @var array<string, list<string>> */
    private const MAP = [
        'owner' => ['cases.view', 'cases.create', 'cases.update', 'cases.assign', 'members.manage'],
        'admin' => ['cases.view', 'cases.create', 'cases.update', 'cases.assign', 'members.manage'],
        'agent' => ['cases.view', 'cases.create', 'cases.update'],
    ];

    public static function allows(string $role, string $permission): bool
    {
        return in_array($permission, self::MAP[$role] ?? [], true);
    }

    public static function canReopen(string $role): bool
    {
        return in_array($role, ['owner', 'admin'], true);
    }
}
