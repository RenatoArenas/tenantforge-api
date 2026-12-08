<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\TenantProfile;
use App\Models\User;
use App\Support\Api;
use App\Support\ListQuery;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

class TenantMemberController extends Controller
{
    public function index(Request $request): JsonResponse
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

        $roles = ListQuery::multi($request, 'role', ['owner', 'admin', 'agent']);

        $tenant = TenantContext::tenant($request);
        $memberships = Membership::query()
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->when($roles !== [], fn ($query) => $query->whereIn('role', $roles))
            ->get();

        $profiles = TenantProfile::query()
            ->whereIn('user_id', $memberships->pluck('user_id'))
            ->get()
            ->keyBy('user_id');

        // Names from landlord users for emails not stored in tenant schema.
        $users = User::query()->whereIn('id', $memberships->pluck('user_id'))->get()->keyBy('id');

        $rows = $memberships->map(function (Membership $membership) use ($profiles, $users) {
            $profile = $profiles->get($membership->user_id);
            $user = $users->get($membership->user_id);

            return [
                'id' => $membership->user_id,
                'display_name' => $profile?->display_name ?? $user?->name,
                'email' => $user?->email,
                'role' => $membership->role,
            ];
        })->values();

        if (! empty($data['q'])) {
            $term = mb_strtolower($data['q']);
            $rows = $rows->filter(function (array $row) use ($term): bool {
                return str_contains(mb_strtolower((string) $row['display_name']), $term)
                    || str_contains(mb_strtolower((string) $row['email']), $term);
            })->values();
        }

        $sort = (string) ($data['sort'] ?? 'display_name');
        $descending = str_starts_with($sort, '-');
        $column = ltrim($sort, '-');
        if (! in_array($column, ['display_name', 'role', 'email'], true)) {
            throw ValidationException::withMessages([
                'sort' => ['Invalid sort. Allowed: display_name, -display_name, role, -role, email, -email.'],
            ]);
        }
        $rows = $rows->sortBy($column, SORT_NATURAL | SORT_FLAG_CASE, $descending)->values();

        // Drop email from public payload (search only); keep assign UI shape.
        $rows = $rows->map(fn (array $row) => [
            'id' => $row['id'],
            'display_name' => $row['display_name'],
            'role' => $row['role'],
        ]);

        $perPage = ListQuery::perPage($request);
        $page = max(1, (int) $request->query('page', 1));
        $total = $rows->count();
        $slice = $rows->slice(($page - 1) * $perPage, $perPage)->values();
        $paginator = new LengthAwarePaginator($slice, $total, $perPage, $page, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);

        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }
}
