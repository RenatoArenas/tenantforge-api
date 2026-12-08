<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Jobs\ProvisionTenantJob;
use App\Models\Membership;
use App\Models\SupportCase;
use App\Models\Tenant;
use App\Models\TenantProfile;
use App\Models\User;
use App\Support\Api;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PlatformTenantController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'sort' => ['sometimes', 'nullable', 'string', 'max:32'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $statuses = ListQuery::multi($request, 'status', [
            Tenant::STATUS_PROVISIONING,
            Tenant::STATUS_READY,
            Tenant::STATUS_FAILED,
            Tenant::STATUS_SUSPENDED,
        ]);

        $query = Tenant::query();
        if ($statuses !== []) {
            $query->whereIn('status', $statuses);
        }
        if (! empty($data['q'])) {
            $term = '%'.$data['q'].'%';
            $query->where(function ($builder) use ($term): void {
                $builder->where('slug', 'ilike', $term)
                    ->orWhere('name', 'ilike', $term);
            });
        }

        ListQuery::applySort($query, $request, ['slug', 'name', 'status', 'created_at'], 'slug');

        $page = $query->paginate(ListQuery::perPage($request));

        return response()->json([
            'data' => collect($page->items())->map(fn (Tenant $tenant) => $this->present($tenant))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:63', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'owner_email' => ['required', 'email'],
        ]);

        $slug = strtolower($data['slug']);

        if (Tenant::query()->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages([
                'slug' => ['Slug already taken.'],
            ]);
        }

        $email = strtolower($data['owner_email']);
        $owner = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $data['name'].' Owner',
                'password' => 'Password1!',
            ],
        );

        $tenant = Tenant::withoutEvents(function () use ($data, $slug) {
            return Tenant::query()->create([
                'id' => (string) Str::uuid(),
                'name' => $data['name'],
                'slug' => $slug,
                'status' => Tenant::STATUS_PROVISIONING,
            ]);
        });

        Membership::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $owner->id,
            'role' => 'owner',
            'is_active' => true,
        ]);

        ProvisionTenantJob::dispatch($tenant->id);

        return response()->json($this->present($tenant->refresh()), 202);
    }

    public function retry(Request $request, string $tenant): JsonResponse
    {
        $model = $this->find($tenant);

        if ($model->status !== Tenant::STATUS_FAILED) {
            return Api::error($request, 'Retry is only allowed from failed.', 'validation_error', 422);
        }

        $model->forceFill([
            'status' => Tenant::STATUS_PROVISIONING,
            'provision_error' => null,
        ])->save();

        ProvisionTenantJob::dispatch($model->id);

        return response()->json($this->present($model->refresh()), 202);
    }

    public function suspend(Request $request, string $tenant): JsonResponse
    {
        $model = $this->find($tenant);
        if (! in_array($model->status, [Tenant::STATUS_READY, Tenant::STATUS_PROVISIONING, Tenant::STATUS_FAILED], true)) {
            return Api::error($request, 'Tenant cannot be suspended from this status.', 'validation_error', 422);
        }

        $model->forceFill(['status' => Tenant::STATUS_SUSPENDED])->save();

        return response()->json($this->present($model));
    }

    public function activate(Request $request, string $tenant): JsonResponse
    {
        $model = $this->find($tenant);
        if ($model->status !== Tenant::STATUS_SUSPENDED) {
            return Api::error($request, 'Only suspended tenants can be activated.', 'validation_error', 422);
        }

        $manager = $model->database()->manager();
        $manager->setConnection((string) config('tenancy.database.central_connection'));
        $schema = (string) $model->database()->getName();
        $hasSchema = $manager->databaseExists($schema);

        if ($hasSchema) {
            $model->forceFill([
                'status' => Tenant::STATUS_READY,
                'provision_error' => null,
            ])->save();

            return response()->json($this->present($model));
        }

        $model->forceFill([
            'status' => Tenant::STATUS_PROVISIONING,
            'provision_error' => null,
        ])->save();
        ProvisionTenantJob::dispatch($model->id);

        return response()->json($this->present($model->refresh()), 202);
    }

    public function members(string $tenant): JsonResponse
    {
        $model = $this->find($tenant);
        $rows = Membership::query()
            ->where('tenant_id', $model->id)
            ->where('is_active', true)
            ->with('user')
            ->orderBy('role')
            ->get()
            ->map(fn (Membership $m) => [
                'id' => (string) $m->user_id,
                'email' => $m->user->email,
                'name' => $m->user->name,
                'role' => $m->role,
            ])
            ->values();

        return response()->json(['data' => $rows]);
    }

    public function usage(Request $request, string $tenant): JsonResponse
    {
        $model = $this->find($tenant);
        $members = Membership::query()->where('tenant_id', $model->id)->where('is_active', true)->count();
        $cases = 0;
        $profiles = 0;

        if ($model->status === Tenant::STATUS_READY) {
            tenancy()->initialize($model);
            $cases = SupportCase::query()->count();
            $profiles = TenantProfile::query()->count();
            tenancy()->end();
        }

        return response()->json([
            'slug' => $model->slug,
            'status' => $model->status,
            'members' => $members,
            'profiles' => $profiles,
            'cases' => $cases,
        ]);
    }

    private function find(string $key): Tenant
    {
        $tenant = Tenant::query()->where('id', $key)->orWhere('slug', $key)->first();

        if (! $tenant) {
            throw new NotFoundHttpException('Tenant not found.');
        }

        return $tenant;
    }

    /**
     * @return array{id: string, name: ?string, slug: ?string, status: ?string, provision_error: ?string}
     */
    private function present(Tenant $tenant): array
    {
        return [
            'id' => (string) $tenant->id,
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'status' => $tenant->status,
            'provision_error' => $tenant->provision_error,
        ];
    }
}
