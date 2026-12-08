<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;

class IssueAccessToken
{
    /**
     * @return array<string, mixed>
     */
    public function __invoke(
        User $user,
        ?string $forcedTid = null,
        ?string $impersonatorId = null,
        ?int $ttlMinutes = null,
    ): array {
        $memberships = Membership::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->with('tenant')
            ->get();

        if ($forcedTid !== null) {
            $tid = $forcedTid;
        } elseif ($user->is_platform_admin || $memberships->count() !== 1) {
            $tid = null;
        } else {
            $only = $memberships->first();
            $tid = $only->tenant->status === Tenant::STATUS_READY
                ? $only->tenant->slug
                : null;
        }

        $claims = [];
        if ($tid !== null) {
            $claims['tid'] = $tid;
        }
        if ($impersonatorId !== null) {
            $claims['imp_by'] = $impersonatorId;
        }

        $guard = auth('api');
        if ($ttlMinutes !== null) {
            $guard->setTTL($ttlMinutes);
        }

        $token = $guard->claims($claims)->login($user);
        // login() keeps the token on the singleton guard; the next HTTP call must read its own header.
        $guard->forgetUser();
        $guard->unsetToken();
        if ($ttlMinutes !== null) {
            $guard->setTTL((int) config('jwt.ttl', 60));
        }

        return [
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => ($ttlMinutes ?? (int) config('jwt.ttl', 60)) * 60,
            'tid' => $tid,
            'imp_by' => $impersonatorId,
            'is_platform_admin' => (bool) $user->is_platform_admin,
            'memberships' => $memberships->map(fn (Membership $membership) => [
                'slug' => $membership->tenant->slug,
                'name' => $membership->tenant->name,
                'role' => $membership->role,
                'status' => $membership->tenant->status,
            ])->values(),
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
        ];
    }
}
