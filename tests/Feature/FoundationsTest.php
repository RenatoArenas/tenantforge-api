<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\ProvisionTenantJob;
use App\Models\Tenant;
use App\Models\TenantProfile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class FoundationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed-demo');
    }

    public function test_login_rules_for_owner_multi_and_platform(): void
    {
        $owner = $this->login('owner@acme.test');
        $this->assertSame('acme', $owner['tid']);
        $this->assertFalse($owner['is_platform_admin']);

        $multi = $this->login('multi@tenantforge.test');
        $this->assertNull($multi['tid']);
        $this->assertCount(2, $multi['memberships']);

        $admin = $this->login('admin@tenantforge.test');
        $this->assertNull($admin['tid']);
        $this->assertTrue($admin['is_platform_admin']);

        $spike = $this->login('spike@tenantforge.test');
        $this->assertSame('demo', $spike['tid']);
    }

    public function test_login_single_membership_not_ready_omits_tid(): void
    {
        Tenant::query()->where('slug', 'acme')->update(['status' => Tenant::STATUS_SUSPENDED]);

        $owner = $this->login('owner@acme.test');
        $this->assertNull($owner['tid']);
        $this->assertSame('suspended', $owner['memberships'][0]['status']);
    }

    public function test_bad_password_and_inactive_user_share_401(): void
    {
        $bad = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@acme.test',
            'password' => 'wrong-password',
        ]);
        $inactive = $this->postJson('/api/v1/auth/login', [
            'email' => 'inactive@acme.test',
            'password' => 'Password1!',
        ]);

        $bad->assertUnauthorized()->assertJsonPath('message', 'Invalid credentials.');
        $inactive->assertUnauthorized()->assertJsonPath('message', 'Invalid credentials.');
        $this->assertSame($bad->json('code'), $inactive->json('code'));
    }

    public function test_me_switch_logout_and_request_id(): void
    {
        $this->getJson('/api/v1/health')->assertOk()->assertHeader('X-Request-Id');

        $owner = $this->login('owner@acme.test');
        $this->withToken($owner['access_token'])
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('profile.display_name', 'Acme Owner')
            ->assertJsonPath('tid', 'acme');

        $multi = $this->login('multi@tenantforge.test');
        $this->withToken($multi['access_token'])
            ->postJson('/api/v1/tenants/switch', ['slug' => 'acme'])
            ->assertOk()
            ->assertJsonPath('tid', 'acme');
        $this->withToken($multi['access_token'])
            ->postJson('/api/v1/tenants/switch', ['slug' => 'globex'])
            ->assertOk()
            ->assertJsonPath('tid', 'globex');

        $this->withToken($owner['access_token'])->postJson('/api/v1/auth/logout')->assertOk();
        $this->withToken($owner['access_token'])->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_tenant_mismatch_and_switch_without_membership(): void
    {
        $owner = $this->login('owner@acme.test');

        $this->withToken($owner['access_token'])
            ->withHeader('X-Tenant', 'globex')
            ->getJson('/api/v1/smoke')
            ->assertForbidden()
            ->assertJsonPath('code', 'tenant_mismatch');

        $this->withToken($owner['access_token'])
            ->postJson('/api/v1/tenants/switch', ['slug' => 'globex'])
            ->assertForbidden()
            ->assertJsonPath('code', 'forbidden');
    }

    public function test_platform_provision_duplicate_and_invalid_slug(): void
    {
        $owner = $this->login('owner@acme.test');
        $this->withToken($owner['access_token'])
            ->postJson('/api/v1/platform/tenants', $this->newcoPayload())
            ->assertForbidden()
            ->assertJsonPath('code', 'forbidden');

        $admin = $this->login('admin@tenantforge.test');
        $created = $this->withToken($admin['access_token'])
            ->postJson('/api/v1/platform/tenants', $this->newcoPayload())
            ->assertStatus(202)
            ->assertJsonPath('slug', 'newco')
            ->assertJsonPath('status', 'ready');

        $this->assertNotNull(DB::selectOne("select 1 from information_schema.schemata where schema_name = 'tenant_newco'"));
        $this->assertSame('newco', $this->login('owner@newco.test')['tid']);

        $this->withToken($admin['access_token'])
            ->postJson('/api/v1/platform/tenants', $this->newcoPayload())
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation_error');

        $this->withToken($admin['access_token'])
            ->postJson('/api/v1/platform/tenants', [
                'name' => 'Bad',
                'slug' => 'Bad_Slug',
                'owner_email' => 'bad@tenantforge.test',
            ])
            ->assertStatus(422);

        $this->assertNotEmpty($created->json('id'));
    }

    public function test_queue_not_running_keeps_tenant_provisioning(): void
    {
        Queue::fake();
        $admin = $this->login('admin@tenantforge.test');

        $this->withToken($admin['access_token'])
            ->postJson('/api/v1/platform/tenants', [
                'name' => 'Hold Co',
                'slug' => 'holdco',
                'owner_email' => 'owner@holdco.test',
            ])
            ->assertStatus(202)
            ->assertJsonPath('status', 'provisioning');

        $this->assertSame('provisioning', Tenant::query()->where('slug', 'holdco')->value('status'));
        Queue::assertPushed(ProvisionTenantJob::class);
    }

    public function test_retry_from_failed_and_second_run_is_idempotent(): void
    {
        $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
        $tenant->forceFill([
            'status' => Tenant::STATUS_FAILED,
            'provision_error' => 'boom',
        ])->save();
        DB::statement('DROP SCHEMA IF EXISTS "tenant_acme" CASCADE');

        $admin = $this->login('admin@tenantforge.test');
        $this->withToken($admin['access_token'])
            ->postJson('/api/v1/platform/tenants/acme/retry-provision')
            ->assertStatus(202);

        $tenant->refresh();
        $this->assertSame(Tenant::STATUS_READY, $tenant->status);
        $this->assertNull($tenant->provision_error);

        tenancy()->initialize($tenant);
        $first = TenantProfile::query()->count();
        tenancy()->end();

        Bus::dispatchSync(new ProvisionTenantJob($tenant->id));

        tenancy()->initialize($tenant);
        $second = TenantProfile::query()->count();
        tenancy()->end();

        $this->assertGreaterThan(0, $first);
        $this->assertSame($first, $second);

        $this->withToken($admin['access_token'])
            ->postJson('/api/v1/platform/tenants/acme/retry-provision')
            ->assertStatus(422);
    }

    public function test_suspended_tenant_blocks_scoped_route(): void
    {
        $owner = $this->login('owner@acme.test');
        $admin = $this->login('admin@tenantforge.test');
        $this->withToken($admin['access_token'])
            ->postJson('/api/v1/platform/tenants/acme/suspend')
            ->assertOk()
            ->assertJsonPath('status', 'suspended');

        // Token still has tid=acme from before suspend; scoped routes must refuse.
        $this->withToken($owner['access_token'])
            ->withHeader('X-Tenant', 'acme')
            ->getJson('/api/v1/smoke')
            ->assertForbidden()
            ->assertJsonPath('code', 'tenant_not_ready');
    }

    public function test_provision_job_does_not_override_suspend(): void
    {
        Queue::fake();
        $admin = $this->login('admin@tenantforge.test');
        $this->withToken($admin['access_token'])
            ->postJson('/api/v1/platform/tenants', [
                'name' => 'Race Co',
                'slug' => 'raceco',
                'owner_email' => 'owner@raceco.test',
            ])
            ->assertStatus(202);

        $tenant = Tenant::query()->where('slug', 'raceco')->firstOrFail();
        $this->assertSame(Tenant::STATUS_PROVISIONING, $tenant->status);

        $this->withToken($admin['access_token'])
            ->postJson('/api/v1/platform/tenants/raceco/suspend')
            ->assertOk()
            ->assertJsonPath('status', 'suspended');

        Bus::dispatchSync(new ProvisionTenantJob($tenant->id));
        $this->assertSame(Tenant::STATUS_SUSPENDED, $tenant->fresh()->status);
    }

    public function test_activate_without_schema_reprovisions(): void
    {
        $admin = $this->login('admin@tenantforge.test');
        $this->withToken($admin['access_token'])
            ->postJson('/api/v1/platform/tenants/acme/suspend')
            ->assertOk();

        DB::statement('DROP SCHEMA IF EXISTS "tenant_acme" CASCADE');

        $this->withToken($admin['access_token'])
            ->postJson('/api/v1/platform/tenants/acme/activate')
            ->assertStatus(202)
            ->assertJsonPath('status', 'ready');

        $this->assertNotNull(DB::selectOne("select 1 from information_schema.schemata where schema_name = 'tenant_acme'"));
        $this->assertSame(Tenant::STATUS_READY, Tenant::query()->where('slug', 'acme')->value('status'));
    }

    public function test_platform_tenant_members_list(): void
    {
        $admin = $this->login('admin@tenantforge.test');
        $this->withToken($admin['access_token'])
            ->getJson('/api/v1/platform/tenants/acme/members')
            ->assertOk()
            ->assertJsonFragment(['email' => 'owner@acme.test'])
            ->assertJsonFragment(['email' => 'agent@acme.test']);
    }

    public function test_profiles_are_isolated_by_schema(): void
    {
        $acme = Tenant::query()->where('slug', 'acme')->firstOrFail();
        $globex = Tenant::query()->where('slug', 'globex')->firstOrFail();

        tenancy()->initialize($acme);
        $acmeNames = TenantProfile::query()->pluck('display_name')->all();
        tenancy()->end();

        tenancy()->initialize($globex);
        $globexNames = TenantProfile::query()->pluck('display_name')->all();
        tenancy()->end();

        $this->assertContains('Acme Owner', $acmeNames);
        $this->assertNotContains('Acme Owner', $globexNames);
        $this->assertContains('Globex Owner', $globexNames);
    }

    public function test_login_rate_limit_and_tampered_jwt(): void
    {
        $token = $this->login('owner@acme.test')['access_token'];
        $tampered = substr($token, 0, -1).($token[-1] === 'a' ? 'b' : 'a');
        $this->withToken($tampered)->getJson('/api/v1/me')->assertUnauthorized();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'rate@tenantforge.test',
                'password' => 'wrong-password',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => 'rate@tenantforge.test',
            'password' => 'wrong-password',
        ])->assertStatus(429)->assertJsonPath('code', 'rate_limited');
    }

    /**
     * @return array{access_token: string, tid: ?string, is_platform_admin: bool, memberships: array<int, mixed>}
     */
    private function login(string $email): array
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => $email,
            'password' => 'Password1!',
        ])->assertOk()->json();
    }

    /**
     * @return array{name: string, slug: string, owner_email: string}
     */
    private function newcoPayload(): array
    {
        return [
            'name' => 'New Co',
            'slug' => 'newco',
            'owner_email' => 'owner@newco.test',
        ];
    }
}
