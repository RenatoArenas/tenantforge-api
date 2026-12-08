<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\IssueAccessToken;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\Tenant;
use App\Support\Api;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TenantSwitchController extends Controller
{
    public function store(Request $request, IssueAccessToken $issueAccessToken): JsonResponse
    {
        $impBy = auth('api')->payload()->get('imp_by');
        if (is_string($impBy) && $impBy !== '') {
            return Api::error($request, 'Stop impersonation before switching tenant.', 'impersonation_switch_forbidden', 403);
        }

        $data = $request->validate([
            'slug' => ['required', 'string', 'max:63', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
        ]);

        $user = auth('api')->user();
        $tenant = Tenant::query()->where('slug', $data['slug'])->first();

        $membership = $tenant
            ? Membership::query()
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $user->id)
                ->where('is_active', true)
                ->first()
            : null;

        if (! $tenant || ! $membership) {
            return Api::error($request, 'No active membership for this tenant.', 'forbidden', 403);
        }

        if ($tenant->status !== Tenant::STATUS_READY) {
            return Api::error($request, 'Tenant is not ready.', 'tenant_not_ready', 403);
        }

        return response()->json($issueAccessToken($user, $tenant->slug));
    }
}
