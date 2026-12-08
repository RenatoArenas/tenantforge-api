<?php

declare(strict_types=1);

namespace App\Actions\Cases;

use App\Models\CaseEvent;
use App\Models\SupportCase;
use App\Support\Api;
use App\Support\Permissions\RolePermissionMap;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class RecordCaseEvent
{
    public function __invoke(Request $request, SupportCase $case, array $data): SupportCase
    {
        $type = $data['type'];
        $role = TenantContext::membership($request)->role;

        return DB::transaction(function () use ($request, $case, $data, $type, $role) {
            if ($type === 'comment') {
                CaseEvent::query()->create([
                    'case_id' => $case->id,
                    'actor_user_id' => auth('api')->id(),
                    'impersonator_id' => TenantContext::impersonatorId(),
                    'type' => 'comment',
                    'body' => $data['body'],
                    'request_id' => $request->headers->get('X-Request-Id'),
                    'created_at' => now(),
                ]);

                return $case->load(['events' => fn ($q) => $q->orderBy('created_at')]);
            }

            if ($type === 'status_changed') {
                $to = $data['to_value'];
                if (! $case->canTransitionTo($to)) {
                    throw new HttpResponseException(
                        Api::error($request, 'Invalid status transition.', 'invalid_transition', 422)
                    );
                }
                if (in_array($case->status, [SupportCase::STATUS_RESOLVED, SupportCase::STATUS_CLOSED], true)
                    && $to === SupportCase::STATUS_OPEN
                    && ! RolePermissionMap::canReopen($role)) {
                    throw new HttpException(403, 'Only owner/admin can reopen a case.');
                }

                CaseEvent::query()->create([
                    'case_id' => $case->id,
                    'actor_user_id' => auth('api')->id(),
                    'impersonator_id' => TenantContext::impersonatorId(),
                    'type' => 'status_changed',
                    'from_value' => $case->status,
                    'to_value' => $to,
                    'request_id' => $request->headers->get('X-Request-Id'),
                    'created_at' => now(),
                ]);

                $case->status = $to;
                $case->closed_at = $to === SupportCase::STATUS_CLOSED ? now() : null;
                $case->save();

                return $case->load(['events' => fn ($q) => $q->orderBy('created_at')]);
            }

            throw ValidationException::withMessages([
                'type' => ['Unsupported event type.'],
            ]);
        });
    }
}
