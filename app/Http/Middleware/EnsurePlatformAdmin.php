<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Api;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlatformAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth('api')->user();

        if (! $user || ! $user->is_platform_admin) {
            return Api::error($request, 'Platform admin required.', 'forbidden', 403);
        }

        return $next($request);
    }
}
