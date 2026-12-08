<?php

use App\Http\Middleware\AssignRequestId;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(AssignRequestId::class);
        $middleware->alias([
            'tenant.match' => \App\Http\Middleware\EnsureJwtTenantMatchesHeader::class,
            'tenant.ready' => \App\Http\Middleware\EnsureTenantReady::class,
            'tenant.init' => \App\Http\Middleware\InitializeTenancyFromHeader::class,
            'platform' => \App\Http\Middleware\EnsurePlatformAdmin::class,
        ]);

        // API-only: never redirect guests to a web login route
        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->is('api/*')) {
                throw new AuthenticationException('Unauthenticated.');
            }

            return '/';
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(function (Request $request): bool {
            return $request->is('api/*') || $request->expectsJson();
        });

        $json401 = function (Request $request) {
            return response()->json([
                'message' => 'Unauthenticated.',
                'code' => 'unauthenticated',
                'request_id' => $request->headers->get('X-Request-Id'),
            ], 401);
        };

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($json401) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return $json401($request);
            }
        });

        $exceptions->render(function (JWTException $e, Request $request) use ($json401) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return $json401($request);
            }
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'code' => 'validation_error',
                    'errors' => $e->errors(),
                    'request_id' => $request->headers->get('X-Request-Id'),
                ], 422);
            }
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Too many attempts.',
                    'code' => 'rate_limited',
                    'request_id' => $request->headers->get('X-Request-Id'),
                ], 429);
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => $e->getMessage() !== '' ? $e->getMessage() : 'Not found.',
                    'code' => 'not_found',
                    'request_id' => $request->headers->get('X-Request-Id'),
                ], 404);
            }
        });
    })->create();
