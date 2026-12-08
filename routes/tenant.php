<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Tenant Routes
|--------------------------------------------------------------------------
|
| Phase 0: unused for product API. Central routes live in routes/api.php.
| Stancl loads this file when config tenancy.routes is true.
|
*/

use Illuminate\Support\Facades\Route;

Route::get('/tenant-ping', function () {
    return response()->json(['tenant' => tenant('id')]);
});
