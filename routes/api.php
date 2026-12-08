<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CaseController;
use App\Http\Controllers\Api\V1\CaseEventController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\ImpersonationController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\PlatformTenantController;
use App\Http\Controllers\Api\V1\SmokeController;
use App\Http\Controllers\Api\V1\TenantMemberController;
use App\Http\Controllers\Api\V1\TenantSwitchController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', HealthController::class);

    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware(['throttle:login-ip', 'throttle:login-email']);

    Route::middleware('auth:api')->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/me', MeController::class);
        Route::post('/tenants/switch', [TenantSwitchController::class, 'store']);

        Route::middleware('platform')->prefix('platform')->group(function () {
            Route::get('/tenants', [PlatformTenantController::class, 'index']);
            Route::post('/tenants', [PlatformTenantController::class, 'store']);
            Route::post('/tenants/{tenant}/retry-provision', [PlatformTenantController::class, 'retry']);
            Route::post('/tenants/{tenant}/suspend', [PlatformTenantController::class, 'suspend']);
            Route::post('/tenants/{tenant}/activate', [PlatformTenantController::class, 'activate']);
            Route::get('/tenants/{tenant}/usage', [PlatformTenantController::class, 'usage']);
            Route::get('/tenants/{tenant}/members', [PlatformTenantController::class, 'members']);
            Route::post('/impersonate', [ImpersonationController::class, 'start']);
            Route::post('/impersonate/stop', [ImpersonationController::class, 'stop']);
        });

        Route::middleware(['tenant.match', 'tenant.ready', 'tenant.init'])->group(function () {
            Route::get('/smoke', SmokeController::class);
            Route::get('/tenant/members', [TenantMemberController::class, 'index']);
            Route::get('/cases', [CaseController::class, 'index']);
            Route::post('/cases', [CaseController::class, 'store']);
            Route::get('/cases/{case}', [CaseController::class, 'show']);
            Route::patch('/cases/{case}', [CaseController::class, 'update']);
            Route::post('/cases/{case}/events', [CaseEventController::class, 'store']);
        });
    });
});
