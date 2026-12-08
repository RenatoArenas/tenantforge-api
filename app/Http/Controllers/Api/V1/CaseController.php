<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Cases\CreateCase;
use App\Actions\Cases\UpdateCase;
use App\Http\Controllers\Controller;
use App\Http\Resources\CaseResource;
use App\Models\SupportCase;
use App\Support\Api;
use App\Support\ListQuery;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CaseController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection|JsonResponse
    {
        if (! TenantContext::can($request, 'cases.view')) {
            return Api::error($request, 'Forbidden.', 'forbidden', 403);
        }

        $data = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'sort' => ['sometimes', 'nullable', 'string', 'max:32'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $statuses = ListQuery::multi($request, 'status', ['open', 'in_progress', 'resolved', 'closed']);
        $priorities = ListQuery::multi($request, 'priority', ['low', 'medium', 'high', 'urgent']);
        $assignees = ListQuery::rawMulti($request, 'assignee_user_id');
        foreach ($assignees as $assignee) {
            if ($assignee !== 'unassigned' && ! Str::isUuid($assignee)) {
                throw ValidationException::withMessages([
                    'assignee_user_id' => ['Each assignee_user_id must be a UUID or unassigned.'],
                ]);
            }
        }

        $query = SupportCase::query();

        if ($statuses !== []) {
            $query->whereIn('status', $statuses);
        }
        if ($priorities !== []) {
            $query->whereIn('priority', $priorities);
        }
        if ($assignees !== []) {
            $query->where(function ($builder) use ($assignees): void {
                $ids = array_values(array_filter($assignees, static fn (string $id) => $id !== 'unassigned'));
                $includeUnassigned = in_array('unassigned', $assignees, true);
                if ($ids !== []) {
                    $builder->whereIn('assignee_user_id', $ids);
                }
                if ($includeUnassigned) {
                    $ids === []
                        ? $builder->whereNull('assignee_user_id')
                        : $builder->orWhereNull('assignee_user_id');
                }
            });
        }
        if (! empty($data['q'])) {
            $term = '%'.$data['q'].'%';
            $query->where(function ($builder) use ($term): void {
                $builder->where('title', 'ilike', $term)
                    ->orWhere('description', 'ilike', $term);
            });
        }

        ListQuery::applySort(
            $query,
            $request,
            ['created_at', 'title', 'status', 'priority'],
            '-created_at',
        );

        return CaseResource::collection($query->paginate(ListQuery::perPage($request)));
    }

    public function store(Request $request, CreateCase $createCase): JsonResponse
    {
        if (! TenantContext::can($request, 'cases.create')) {
            return Api::error($request, 'Forbidden.', 'forbidden', 403);
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string'],
            'priority' => ['sometimes', Rule::in(['low', 'medium', 'high', 'urgent'])],
        ]);

        $case = $createCase($request, $data);

        return (new CaseResource($case))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $case): CaseResource|JsonResponse
    {
        if (! TenantContext::can($request, 'cases.view')) {
            return Api::error($request, 'Forbidden.', 'forbidden', 403);
        }

        $model = SupportCase::query()->with(['events' => fn ($q) => $q->orderBy('created_at')])->find($case);
        if (! $model) {
            return Api::error($request, 'Case not found.', 'not_found', 404);
        }

        return new CaseResource($model);
    }

    public function update(Request $request, string $case, UpdateCase $updateCase): CaseResource|JsonResponse
    {
        if (! TenantContext::can($request, 'cases.update')) {
            return Api::error($request, 'Forbidden.', 'forbidden', 403);
        }

        $model = SupportCase::query()->find($case);
        if (! $model) {
            return Api::error($request, 'Case not found.', 'not_found', 404);
        }

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'description' => ['sometimes', 'string'],
            'priority' => ['sometimes', Rule::in(['low', 'medium', 'high', 'urgent'])],
            'assignee_user_id' => ['sometimes', 'nullable', 'uuid'],
        ]);

        try {
            $model = $updateCase($request, $model, $data);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return Api::error($request, $e->getMessage(), 'forbidden', $e->getStatusCode());
        }

        return new CaseResource($model);
    }
}
