<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SmokeController extends Controller
{
    /**
     * Protected route used by QA-0-004 / QA-0-005.
     * With tenant middleware: proves tid + X-Tenant match and schema is reachable.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $tid = auth('api')->payload()->get('tid');
        $headerTenant = $request->header('X-Tenant');

        $schemaExists = false;
        $spikeNotesCount = null;

        $tenant = Tenant::query()->find($tid);
        if ($tenant) {
            tenancy()->initialize($tenant);
            $schemaExists = true;
            if (Schema::hasTable('spike_notes')) {
                $spikeNotesCount = DB::table('spike_notes')->count();
            }
            tenancy()->end();
        }

        return response()->json([
            'message' => 'smoke ok',
            'user_id' => auth('api')->id(),
            'tid' => $tid,
            'x_tenant' => $headerTenant,
            'tenant_initialized' => $schemaExists,
            'spike_notes_count' => $spikeNotesCount,
            'request_id' => $request->headers->get('X-Request-Id'),
        ]);
    }
}
