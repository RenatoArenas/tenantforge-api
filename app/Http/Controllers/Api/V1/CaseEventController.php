<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Cases\RecordCaseEvent;
use App\Http\Controllers\Controller;
use App\Http\Resources\CaseResource;
use App\Models\SupportCase;
use App\Support\Api;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CaseEventController extends Controller
{
    public function store(Request $request, string $case, RecordCaseEvent $recordCaseEvent): CaseResource|JsonResponse
    {
        if (! TenantContext::can($request, 'cases.update')) {
            return Api::error($request, 'Forbidden.', 'forbidden', 403);
        }

        $model = SupportCase::query()->find($case);
        if (! $model) {
            return Api::error($request, 'Case not found.', 'not_found', 404);
        }

        $data = $request->validate([
            'type' => ['required', Rule::in(['comment', 'status_changed'])],
            'body' => ['required_if:type,comment', 'nullable', 'string'],
            'to_value' => ['required_if:type,status_changed', 'nullable', Rule::in([
                SupportCase::STATUS_OPEN,
                SupportCase::STATUS_IN_PROGRESS,
                SupportCase::STATUS_RESOLVED,
                SupportCase::STATUS_CLOSED,
            ])],
        ]);

        try {
            $model = $recordCaseEvent($request, $model, $data);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return Api::error($request, $e->getMessage(), 'forbidden', $e->getStatusCode());
        }

        return new CaseResource($model);
    }
}
