<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\TenantProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = auth('api')->user();
        $tid = auth('api')->payload()->get('tid');

        $memberships = Membership::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->with('tenant')
            ->get();

        $profile = null;
        if (is_string($tid) && $tid !== '') {
            $tenant = Tenant::query()->where('slug', $tid)->first();
            if ($tenant && $tenant->status === Tenant::STATUS_READY) {
                tenancy()->initialize($tenant);
                $row = TenantProfile::query()->where('user_id', $user->id)->first();
                tenancy()->end();
                if ($row) {
                    $profile = [
                        'display_name' => $row->display_name,
                        'title' => $row->title,
                    ];
                }
            }
        }

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_platform_admin' => (bool) $user->is_platform_admin,
            ],
            'tid' => $tid,
            'memberships' => $memberships->map(fn (Membership $membership) => [
                'slug' => $membership->tenant->slug,
                'name' => $membership->tenant->name,
                'role' => $membership->role,
                'status' => $membership->tenant->status,
            ])->values(),
            'profile' => $profile,
            'request_id' => $request->headers->get('X-Request-Id'),
        ]);
    }
}
