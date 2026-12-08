<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Membership;
use App\Models\Tenant;
use App\Models\TenantProfile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Throwable;

class ProvisionTenantJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public string $tenantId) {}

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->tenantId))->expireAfter(90)];
    }

    public function handle(): void
    {
        $tenant = Tenant::query()->find($this->tenantId);

        if (! $tenant || $tenant->status === Tenant::STATUS_SUSPENDED) {
            return;
        }

        $profiles = Membership::query()
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->with('user')
            ->get()
            ->map(fn (Membership $membership) => [
                'user_id' => $membership->user_id,
                'display_name' => $membership->user->name,
            ]);

        $initialized = false;

        try {
            $manager = $tenant->database()->manager();
            $manager->setConnection((string) config('tenancy.database.central_connection'));
            $schema = (string) $tenant->database()->getName();

            if (! $manager->databaseExists($schema)) {
                $manager->createDatabase($tenant);
            }

            tenancy()->initialize($tenant);
            $initialized = true;

            Artisan::call('migrate', [
                '--force' => true,
                '--path' => [database_path('migrations/tenant')],
                '--realpath' => true,
            ]);

            foreach ($profiles as $row) {
                $profile = TenantProfile::query()->firstOrNew([
                    'user_id' => $row['user_id'],
                ]);
                $profile->display_name = $row['display_name'];
                $profile->is_active = true;
                $profile->save();
            }

            tenancy()->end();
            $initialized = false;

            // Do not clobber suspend/failed if status changed while the job ran.
            Tenant::query()
                ->whereKey($tenant->id)
                ->where('status', Tenant::STATUS_PROVISIONING)
                ->update([
                    'status' => Tenant::STATUS_READY,
                    'provision_error' => null,
                ]);
        } catch (Throwable $e) {
            if ($initialized) {
                tenancy()->end();
            }

            Tenant::query()
                ->whereKey($tenant->id)
                ->where('status', Tenant::STATUS_PROVISIONING)
                ->update([
                    'status' => Tenant::STATUS_FAILED,
                    'provision_error' => $e->getMessage(),
                ]);
        }
    }
}
