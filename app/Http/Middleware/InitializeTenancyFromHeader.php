<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class InitializeTenancyFromHeader
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = TenantContext::tenant($request);
        tenancy()->initialize($tenant);

        try {
            return $next($request);
        } finally {
            if (tenancy()->initialized) {
                tenancy()->end();
            }
        }
    }
}
