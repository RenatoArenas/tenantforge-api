<?php

declare(strict_types=1);

namespace App\Actions\Cases;

use App\Models\CaseEvent;
use App\Models\Membership;
use App\Models\SupportCase;
use App\Support\Permissions\RolePermissionMap;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

class UpdateCase
{
    public function __invoke(Request $request, SupportCase $case, array $data): SupportCase
    {
        $role = TenantContext::membership($request)->role;
        $canAssign = RolePermissionMap::allows($role, 'cases.assign');

        return DB::transaction(function () use ($request, $case, $data, $canAssign) {
            if (array_key_exists('title', $data) && $data['title'] !== $case->title) {
                CaseEvent::query()->create([
                    'case_id' => $case->id,
                    'actor_user_id' => auth('api')->id(),
                    'impersonator_id' => TenantContext::impersonatorId(),
                    'type' => 'title_changed',
                    'from_value' => $case->title,
                    'to_value' => $data['title'],
                    'request_id' => $request->headers->get('X-Request-Id'),
                    'created_at' => now(),
                ]);
                $case->title = $data['title'];
            }
            if (array_key_exists('description', $data) && $data['description'] !== $case->description) {
                CaseEvent::query()->create([
                    'case_id' => $case->id,
                    'actor_user_id' => auth('api')->id(),
                    'impersonator_id' => TenantContext::impersonatorId(),
                    'type' => 'description_changed',
                    'from_value' => null,
                    'to_value' => null,
                    'request_id' => $request->headers->get('X-Request-Id'),
                    'created_at' => now(),
                ]);
                $case->description = $data['description'];
            }
            if (array_key_exists('priority', $data) && $data['priority'] !== $case->priority) {
                CaseEvent::query()->create([
                    'case_id' => $case->id,
                    'actor_user_id' => auth('api')->id(),
                    'impersonator_id' => TenantContext::impersonatorId(),
                    'type' => 'priority_changed',
                    'from_value' => $case->priority,
                    'to_value' => $data['priority'],
                    'request_id' => $request->headers->get('X-Request-Id'),
                    'created_at' => now(),
                ]);
                $case->priority = $data['priority'];
            }
            if (array_key_exists('assignee_user_id', $data)) {
                $assignee = $data['assignee_user_id'];
                if ($assignee !== null && $assignee !== auth('api')->id() && ! $canAssign) {
                    throw new HttpException(403, 'Assigning another user requires cases.assign.');
                }
                if ($assignee !== null) {
                    $tenantId = (string) tenant('id');
                    $member = Membership::query()
                        ->where('tenant_id', $tenantId)
                        ->where('user_id', $assignee)
                        ->where('is_active', true)
                        ->exists();
                    if (! $member) {
                        throw new HttpException(422, 'Assignee must be an active member of this tenant.');
                    }
                }
                if ($assignee !== $case->assignee_user_id) {
                    CaseEvent::query()->create([
                        'case_id' => $case->id,
                        'actor_user_id' => auth('api')->id(),
                        'impersonator_id' => TenantContext::impersonatorId(),
                        'type' => 'assigned',
                        'from_value' => $case->assignee_user_id,
                        'to_value' => $assignee,
                        'request_id' => $request->headers->get('X-Request-Id'),
                        'created_at' => now(),
                    ]);
                    $case->assignee_user_id = $assignee;
                }
            }

            $case->save();

            return $case->load(['events' => fn ($q) => $q->orderBy('created_at')]);
        });
    }
}
