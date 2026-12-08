<?php

declare(strict_types=1);

namespace App\Support\Auditing;

use App\Models\AuditLog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;

class AuditLogger
{
    public function write(Request $request, string $action, array $payload = [], ?string $tenantId = null): void
    {
        AuditLog::query()->create([
            'actor_user_id' => auth('api')->id(),
            'impersonator_id' => TenantContext::impersonatorId(),
            'tenant_id' => $tenantId,
            'action' => $action,
            'payload' => $payload,
            'request_id' => $request->headers->get('X-Request-Id'),
            'ip' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
