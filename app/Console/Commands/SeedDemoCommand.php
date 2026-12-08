<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\ProvisionTenantJob;
use App\Models\CaseEvent;
use App\Models\Membership;
use App\Models\SupportCase;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;

class SeedDemoCommand extends Command
{
    protected $signature = 'db:seed-demo';

    protected $description = 'Ensure demo users, memberships, and ready tenant schemas';

    public function handle(): int
    {
        $spike = $this->user('spike@tenantforge.test', 'Spike User');
        $this->user('admin@tenantforge.test', 'Platform Admin', platformAdmin: true);
        $acmeOwner = $this->user('owner@acme.test', 'Acme Owner');
        $acmeAdmin = $this->user('admin@acme.test', 'Acme Admin');
        $acmeAgent = $this->user('agent@acme.test', 'Acme Agent');
        $globexOwner = $this->user('owner@globex.test', 'Globex Owner');
        $globexAgent = $this->user('agent@globex.test', 'Globex Agent');
        $multi = $this->user('multi@tenantforge.test', 'Multi User');
        $inactive = $this->user('inactive@acme.test', 'Inactive User', active: false);

        $demo = $this->tenant('demo', 'Demo');
        $acme = $this->tenant('acme', 'Acme Corp');
        $globex = $this->tenant('globex', 'Globex LLC');

        $this->membership($demo, $spike, 'owner');
        $this->membership($acme, $acmeOwner, 'owner');
        $this->membership($acme, $acmeAdmin, 'admin');
        $this->membership($acme, $acmeAgent, 'agent');
        $this->membership($acme, $multi, 'owner');
        $this->membership($acme, $inactive, 'agent');
        $this->membership($globex, $globexOwner, 'owner');
        $this->membership($globex, $globexAgent, 'agent');
        $this->membership($globex, $multi, 'agent');

        foreach ([$demo, $acme, $globex] as $tenant) {
            Bus::dispatchSync(new ProvisionTenantJob($tenant->id));
        }

        $this->seedCases($acme->fresh(), $acmeOwner, [
            ['Billing portal blank', SupportCase::STATUS_OPEN],
            ['VPN dropouts on floor 3', SupportCase::STATUS_IN_PROGRESS],
            ['Printer jammed in lobby', SupportCase::STATUS_CLOSED],
        ]);
        $this->seedCases($globex->fresh(), $globexOwner, [
            ['Warehouse scanner offline', SupportCase::STATUS_OPEN],
            ['SSO cert rotation', SupportCase::STATUS_IN_PROGRESS],
        ]);

        $this->info('Demo seed ready: demo, acme, globex. Password Password1!');

        return self::SUCCESS;
    }

    /**
     * @param  list<array{0: string, 1: string}>  $rows
     */
    private function seedCases(Tenant $tenant, User $creator, array $rows): void
    {
        if ($tenant->status !== Tenant::STATUS_READY) {
            return;
        }

        tenancy()->initialize($tenant);
        if (SupportCase::query()->exists()) {
            tenancy()->end();

            return;
        }

        foreach ($rows as [$title, $status]) {
            $case = SupportCase::query()->create([
                'title' => $title,
                'description' => 'Seed case for '.$tenant->slug,
                'status' => $status,
                'priority' => 'medium',
                'created_by' => $creator->id,
                'closed_at' => $status === SupportCase::STATUS_CLOSED ? now() : null,
            ]);
            CaseEvent::query()->create([
                'case_id' => $case->id,
                'actor_user_id' => $creator->id,
                'type' => 'created',
                'created_at' => now(),
            ]);
            if ($status !== SupportCase::STATUS_OPEN) {
                CaseEvent::query()->create([
                    'case_id' => $case->id,
                    'actor_user_id' => $creator->id,
                    'type' => 'status_changed',
                    'from_value' => SupportCase::STATUS_OPEN,
                    'to_value' => $status,
                    'created_at' => now(),
                ]);
            }
        }
        tenancy()->end();
    }

    private function user(string $email, string $name, bool $platformAdmin = false, bool $active = true): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);
        $user->name = $name;
        $user->password = 'Password1!';
        $user->is_platform_admin = $platformAdmin;
        $user->is_active = $active;
        $user->save();

        return $user;
    }

    private function tenant(string $slug, string $name): Tenant
    {
        $tenant = Tenant::query()->where('slug', $slug)->first()
            ?? Tenant::query()->find($slug);

        if (! $tenant) {
            return Tenant::withoutEvents(function () use ($slug, $name) {
                return Tenant::query()->create([
                    'id' => (string) Str::uuid(),
                    'name' => $name,
                    'slug' => $slug,
                    'status' => Tenant::STATUS_PROVISIONING,
                ]);
            });
        }

        $tenant->name = $name;
        $tenant->slug = $slug;
        if ($tenant->status !== Tenant::STATUS_READY) {
            $tenant->status = Tenant::STATUS_PROVISIONING;
            $tenant->provision_error = null;
        }
        $tenant->save();

        return $tenant;
    }

    private function membership(Tenant $tenant, User $user, string $role): void
    {
        $membership = Membership::query()->firstOrNew([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
        ]);
        $membership->role = $role;
        $membership->is_active = true;
        $membership->save();
    }
}
