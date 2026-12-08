<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Membership;
use App\Models\Tenant;
use App\Support\Api;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantReady
{
    public function handle(Request $request, Closure $next): Response
    {
        $slug = (string) $request->header('X-Tenant');
        $tenant = Tenant::query()->where('slug', $slug)->first();

        if (! $tenant || $tenant->status !== Tenant::STATUS_READY) {
            return Api::error($request, 'Tenant is not ready.', 'tenant_not_ready', 403);
        }

        $membership = Membership::query()
            ->where('tenant_id', $tenant->id)
            ->where('user_id', auth('api')->id())
            ->where('is_active', true)
            ->first();

        if (! $membership) {
            return Api::error($request, 'No active membership for this tenant.', 'forbidden', 403);
        }

        $request->attributes->set('tenant', $tenant);
        $request->attributes->set('membership', $membership);

        return $next($request);
    }
}
