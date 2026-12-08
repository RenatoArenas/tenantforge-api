<?php

declare(strict_types=1);

namespace App\Actions\Cases;

use App\Models\CaseEvent;
use App\Models\SupportCase;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CreateCase
{
    public function __invoke(Request $request, array $data): SupportCase
    {
        return DB::transaction(function () use ($request, $data) {
            $case = SupportCase::query()->create([
                'title' => $data['title'],
                'description' => $data['description'],
                'status' => SupportCase::STATUS_OPEN,
                'priority' => $data['priority'] ?? 'medium',
                'created_by' => auth('api')->id(),
            ]);

            CaseEvent::query()->create([
                'case_id' => $case->id,
                'actor_user_id' => auth('api')->id(),
                'impersonator_id' => TenantContext::impersonatorId(),
                'type' => 'created',
                'request_id' => $request->headers->get('X-Request-Id'),
                'created_at' => now(),
            ]);

            return $case->load('events');
        });
    }
}
