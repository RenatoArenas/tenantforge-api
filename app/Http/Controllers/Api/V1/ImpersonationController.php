<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\IssueAccessToken;
use App\Http\Controllers\Controller;
use App\Models\ImpersonationLog;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Api;
use App\Support\Auditing\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Throwable;

class ImpersonationController extends Controller
{
    public function start(Request $request, IssueAccessToken $issueAccessToken, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'tenant_slug' => ['required', 'string', 'max:63'],
            'user_id' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        $tenant = Tenant::query()->where('slug', $data['tenant_slug'])->first();
        if (! $tenant || $tenant->status !== Tenant::STATUS_READY) {
            return Api::error($request, 'Tenant is not ready.', 'tenant_not_ready', 403);
        }

        $target = User::query()->find($data['user_id']);
        $membership = $target
            ? Membership::query()
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $target->id)
                ->where('is_active', true)
                ->first()
            : null;

        if (! $target || ! $target->is_active || ! $membership) {
            return Api::error($request, 'Target user has no active membership in that tenant.', 'forbidden', 403);
        }

        $admin = auth('api')->user();
        $issued = $issueAccessToken($target, $tenant->slug, (string) $admin->id, 15);
        $payload = JWTAuth::setToken($issued['access_token'])->getPayload();
        $jti = (string) $payload->get('jti');

        ImpersonationLog::query()->create([
            'impersonator_id' => $admin->id,
            'target_user_id' => $target->id,
            'tenant_id' => $tenant->id,
            'reason' => $data['reason'],
            'jti' => $jti,
            'started_at' => now(),
        ]);

        $audit->write($request, 'impersonation.start', [
            'target_user_id' => $target->id,
            'tenant_slug' => $tenant->slug,
            'reason' => $data['reason'],
            'jti' => $jti,
        ], $tenant->id);

        return response()->json($issued);
    }

    public function stop(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'access_token' => ['required', 'string'],
        ]);

        try {
            $payload = JWTAuth::setToken($data['access_token'])->getPayload();
        } catch (Throwable) {
            return Api::error($request, 'Invalid impersonation token.', 'unauthenticated', 401);
        }

        $jti = (string) $payload->get('jti');
        $impBy = $payload->get('imp_by');
        if (! is_string($impBy) || $impBy === '') {
            return Api::error($request, 'Token is not an impersonation session.', 'validation_error', 422);
        }

        $log = ImpersonationLog::query()
            ->where('jti', $jti)
            ->whereNull('ended_at')
            ->first();

        try {
            JWTAuth::setToken($data['access_token'])->invalidate(true);
        } catch (Throwable) {
            // Already blacklisted or expired — still close the log.
        }

        if ($log) {
            $log->forceFill(['ended_at' => now()])->save();
            $audit->write($request, 'impersonation.stop', [
                'jti' => $jti,
                'target_user_id' => $log->target_user_id,
            ], $log->tenant_id);
        }

        return response()->json([
            'message' => 'Impersonation stopped.',
            'request_id' => $request->headers->get('X-Request-Id'),
        ]);
    }
}
