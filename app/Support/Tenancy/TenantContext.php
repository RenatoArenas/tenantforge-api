<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Models\Membership;
use App\Models\Tenant;
use App\Support\Permissions\RolePermissionMap;
use Illuminate\Http\Request;

class TenantContext
{
    public static function tenant(Request $request): Tenant
    {
        /** @var Tenant $tenant */
        $tenant = $request->attributes->get('tenant');

        return $tenant;
    }

    public static function membership(Request $request): Membership
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('membership');

        return $membership;
    }

    public static function can(Request $request, string $permission): bool
    {
        return RolePermissionMap::allows(self::membership($request)->role, $permission);
    }

    public static function impersonatorId(): ?string
    {
        $value = auth('api')->payload()->get('imp_by');

        return is_string($value) && $value !== '' ? $value : null;
    }
}
