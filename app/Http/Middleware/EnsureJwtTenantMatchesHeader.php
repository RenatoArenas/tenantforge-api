<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 0 spike: JWT claim `tid` must equal header `X-Tenant` when both are present.
 * Later phases require both on every tenant-scoped route.
 */
class EnsureJwtTenantMatchesHeader
{
    public function handle(Request $request, Closure $next): Response
    {
        $headerTenant = $request->header('X-Tenant');
        $tokenTenant = auth('api')->payload()->get('tid');

        if ($headerTenant === null || $headerTenant === '') {
            return response()->json([
                'message' => 'Tenant context required.',
                'code' => 'tenant_context_required',
                'request_id' => $request->headers->get('X-Request-Id'),
            ], 403);
        }

        if ($tokenTenant === null || $tokenTenant === '') {
            return response()->json([
                'message' => 'Tenant claim missing from token.',
                'code' => 'tenant_context_required',
                'request_id' => $request->headers->get('X-Request-Id'),
            ], 403);
        }

        if ((string) $headerTenant !== (string) $tokenTenant) {
            return response()->json([
                'message' => 'Tenant header does not match token claim.',
                'code' => 'tenant_mismatch',
                'request_id' => $request->headers->get('X-Request-Id'),
            ], 403);
        }

        return $next($request);
    }
}
