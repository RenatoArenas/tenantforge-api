<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\SupportCase;
use App\Models\Tenant;
use App\Models\User;
use Tests\TestCase;

class DomainTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed-demo');
    }

    public function test_create_list_filter_and_timeline(): void
    {
        $owner = $this->login('owner@acme.test');
        $created = $this->withToken($owner['access_token'])
            ->withHeader('X-Tenant', 'acme')
            ->postJson('/api/v1/cases', [
                'title' => 'New laptop request',
                'description' => 'Need a laptop',
                'priority' => 'high',
            ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'New laptop request');

        $caseId = $created->json('data.id');
        $this->assertNotEmpty($created->json('data.events'));

        $this->withToken($owner['access_token'])
            ->withHeader('X-Tenant', 'acme')
            ->getJson('/api/v1/cases?status=open')
            ->assertOk()
            ->assertJsonFragment(['title' => 'New laptop request']);

        $this->withToken($owner['access_token'])
            ->withHeader('X-Tenant', 'acme')
            ->getJson('/api/v1/cases?q=laptop&priority=high&sort=title')
            ->assertOk()
            ->assertJsonFragment(['title' => 'New laptop request']);

        $multi = $this->withToken($owner['access_token'])
            ->withHeader('X-Tenant', 'acme')
            ->getJson('/api/v1/cases?status=open,in_progress&priority=high,medium&sort=title')
            ->assertOk()
            ->json('data');
        foreach ($multi as $row) {
            $this->assertContains($row['status'], ['open', 'in_progress']);
            $this->assertContains($row['priority'], ['high', 'medium']);
        }

        $this->withToken($owner['access_token'])
            ->withHeader('X-Tenant', 'acme')
            ->getJson('/api/v1/cases?assignee_user_id=unassigned&sort=-created_at')
            ->assertOk();

        $this->withToken($owner['access_token'])
            ->withHeader('X-Tenant', 'acme')
            ->getJson('/api/v1/cases?sort=nope')
            ->assertStatus(422);

        $this->withToken($owner['access_token'])
            ->withHeader('X-Tenant', 'acme')
            ->getJson('/api/v1/cases?status=open,nope')
            ->assertStatus(422);

        $this->withToken($owner['access_token'])
            ->withHeader('X-Tenant', 'acme')
            ->postJson("/api/v1/cases/{$caseId}/events", [
                'type' => 'status_changed',
                'to_value' => 'in_progress',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');

        $this->withToken($owner['access_token'])
            ->withHeader('X-Tenant', 'acme')
            ->postJson("/api/v1/cases/{$caseId}/events", [
                'type' => 'comment',
                'body' => 'Working on it',
            ])
            ->assertOk()
            ->assertJsonFragment(['body' => 'Working on it']);

        $show = $this->withToken($owner['access_token'])
            ->withHeader('X-Tenant', 'acme')
            ->getJson("/api/v1/cases/{$caseId}")
            ->assertOk();
        $types = collect($show->json('data.events'))->pluck('type')->all();
        $this->assertSame(['created', 'status_changed', 'comment'], $types);

        $this->withToken($owner['access_token'])
            ->withHeader('X-Tenant', 'acme')
            ->patchJson("/api/v1/cases/{$caseId}", [
                'title' => 'New laptop request v2',
                'description' => 'Need a laptop ASAP',
            ])
            ->assertOk();

        $typesAfter = collect(
            $this->withToken($owner['access_token'])
                ->withHeader('X-Tenant', 'acme')
                ->getJson("/api/v1/cases/{$caseId}")
                ->json('data.events')
        )->pluck('type')->all();
        $this->assertContains('title_changed', $typesAfter);
        $this->assertContains('description_changed', $typesAfter);
    }

    public function test_isolation_across_tenants(): void
    {
        $acme = $this->login('owner@acme.test');
        $globex = $this->login('owner@globex.test');

        $acmeList = $this->withToken($acme['access_token'])
            ->withHeader('X-Tenant', 'acme')
            ->getJson('/api/v1/cases')
            ->assertOk()
            ->json('data');
        $globexList = $this->withToken($globex['access_token'])
            ->withHeader('X-Tenant', 'globex')
            ->getJson('/api/v1/cases')
            ->assertOk()
            ->json('data');

        $acmeTitles = collect($acmeList)->pluck('title');
        $globexTitles = collect($globexList)->pluck('title');
        $this->assertTrue($acmeTitles->contains('Billing portal blank'));
        $this->assertFalse($globexTitles->contains('Billing portal blank'));
        $this->assertTrue($globexTitles->contains('Warehouse scanner offline'));

        $acmeId = collect($acmeList)->firstWhere('title', 'Billing portal blank')['id'];

        $this->withToken($globex['access_token'])
            ->withHeader('X-Tenant', 'globex')
            ->getJson("/api/v1/cases/{$acmeId}")
            ->assertNotFound();

        $this->withToken($globex['access_token'])
            ->withHeader('X-Tenant', 'globex')
            ->patchJson("/api/v1/cases/{$acmeId}", ['title' => 'hacked'])
            ->assertNotFound();

        $this->withToken($acme['access_token'])
            ->withHeader('X-Tenant', 'globex')
            ->getJson('/api/v1/cases')
            ->assertForbidden()
            ->assertJsonPath('code', 'tenant_mismatch');
    }

    public function test_assign_rules_for_admin_and_agent(): void
    {
        $admin = $this->login('admin@acme.test');
        $agent = $this->login('agent@acme.test');
        $agentUser = User::query()->where('email', 'agent@acme.test')->firstOrFail();
        $ownerUser = User::query()->where('email', 'owner@acme.test')->firstOrFail();

        $caseId = $this->withToken($admin['access_token'])
            ->withHeader('X-Tenant', 'acme')
            ->postJson('/api/v1/cases', [
                'title' => 'Assign me',
                'description' => 'RBAC',
            ])
            ->json('data.id');

        $this->withToken($admin['access_token'])
            ->withHeader('X-Tenant', 'acme')
            ->patchJson("/api/v1/cases/{$caseId}", ['assignee_user_id' => $agentUser->id])
            ->assertOk()
            ->assertJsonPath('data.assignee_user_id', $agentUser->id);

        $this->withToken($agent['access_token'])
            ->withHeader('X-Tenant', 'acme')
            ->patchJson("/api/v1/cases/{$caseId}", ['assignee_user_id' => $ownerUser->id])
            ->assertForbidden();

        $this->withToken($agent['access_token'])
            ->withHeader('X-Tenant', 'acme')
            ->patchJson("/api/v1/cases/{$caseId}", ['assignee_user_id' => $agentUser->id])
            ->assertOk()
            ->assertJsonPath('data.assignee_user_id', $agentUser->id);

        $foreign = User::query()->where('email', 'owner@globex.test')->firstOrFail();
        $this->withToken($admin['access_token'])
            ->withHeader('X-Tenant', 'acme')
            ->patchJson("/api/v1/cases/{$caseId}", ['assignee_user_id' => $foreign->id])
            ->assertStatus(422);
    }

    public function test_invalid_transition_and_members(): void
    {
        $owner = $this->login('owner@acme.test');
        $caseId = collect(
            $this->withToken($owner['access_token'])
                ->withHeader('X-Tenant', 'acme')
                ->getJson('/api/v1/cases')
                ->json('data')
        )->firstWhere('status', SupportCase::STATUS_OPEN)['id'];

        $this->withToken($owner['access_token'])
            ->withHeader('X-Tenant', 'acme')
            ->postJson("/api/v1/cases/{$caseId}/events", [
                'type' => 'status_changed',
                'to_value' => 'resolved',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_transition');

        $this->withToken($owner['access_token'])
            ->withHeader('X-Tenant', 'acme')
            ->getJson('/api/v1/tenant/members')
            ->assertOk()
            ->assertJsonFragment(['display_name' => 'Acme Owner']);

        $this->withToken($owner['access_token'])
            ->withHeader('X-Tenant', 'acme')
            ->getJson('/api/v1/tenant/members?role=agent,owner&q=Acme&sort=display_name')
            ->assertOk()
            ->assertJsonFragment(['display_name' => 'Acme Agent'])
            ->assertJsonFragment(['display_name' => 'Acme Owner']);

        $platform = $this->login('admin@tenantforge.test');
        $tenants = $this->withToken($platform['access_token'])
            ->getJson('/api/v1/platform/tenants?status=ready,suspended&q=acme&sort=slug')
            ->assertOk()
            ->assertJsonFragment(['slug' => 'acme']);
        $this->assertGreaterThanOrEqual(1, $tenants->json('meta.total'));
    }

    public function test_impersonation_flow_and_guards(): void
    {
        $platform = $this->login('admin@tenantforge.test');
        $agent = User::query()->where('email', 'agent@acme.test')->firstOrFail();

        $this->withToken($this->login('owner@acme.test')['access_token'])
            ->postJson('/api/v1/platform/impersonate', [
                'tenant_slug' => 'acme',
                'user_id' => $agent->id,
                'reason' => 'support ticket 99',
            ])
            ->assertForbidden();

        $this->withToken($platform['access_token'])
            ->postJson('/api/v1/platform/impersonate', [
                'tenant_slug' => 'acme',
                'user_id' => $agent->id,
                'reason' => 'ab',
            ])
            ->assertStatus(422);

        $ghost = User::query()->where('email', 'owner@globex.test')->firstOrFail();
        $this->withToken($platform['access_token'])
            ->postJson('/api/v1/platform/impersonate', [
                'tenant_slug' => 'acme',
                'user_id' => $ghost->id,
                'reason' => 'wrong tenant membership',
            ])
            ->assertForbidden();

        $session = $this->withToken($platform['access_token'])
            ->postJson('/api/v1/platform/impersonate', [
                'tenant_slug' => 'acme',
                'user_id' => $agent->id,
                'reason' => 'support ticket 99',
            ])
            ->assertOk()
            ->assertJsonPath('tid', 'acme')
            ->assertJsonPath('imp_by', User::query()->where('email', 'admin@tenantforge.test')->value('id'));

        $impToken = $session['access_token'];

        $created = $this->withToken($impToken)
            ->withHeader('X-Tenant', 'acme')
            ->postJson('/api/v1/cases', [
                'title' => 'Impersonated case',
                'description' => 'by admin as agent',
            ])
            ->assertCreated();
        $events = $created->json('data.events');
        $this->assertNotNull($events[0]['impersonator_id']);

        $this->withToken($impToken)
            ->postJson('/api/v1/tenants/switch', ['slug' => 'globex'])
            ->assertForbidden()
            ->assertJsonPath('code', 'impersonation_switch_forbidden');

        $this->withToken($platform['access_token'])
            ->postJson('/api/v1/platform/impersonate/stop', ['access_token' => $impToken])
            ->assertOk();

        $this->withToken($impToken)
            ->withHeader('X-Tenant', 'acme')
            ->getJson('/api/v1/cases')
            ->assertUnauthorized();
    }

    public function test_usage_and_activate(): void
    {
        $platform = $this->login('admin@tenantforge.test');

        $this->withToken($platform['access_token'])
            ->getJson('/api/v1/platform/tenants/acme/usage')
            ->assertOk()
            ->assertJsonPath('slug', 'acme')
            ->assertJsonPath('status', 'ready');

        $this->assertGreaterThanOrEqual(3, $this->withToken($platform['access_token'])
            ->getJson('/api/v1/platform/tenants/acme/usage')
            ->json('cases'));

        $this->withToken($platform['access_token'])
            ->postJson('/api/v1/platform/tenants/acme/suspend')
            ->assertOk();
        $this->withToken($platform['access_token'])
            ->postJson('/api/v1/platform/tenants/acme/activate')
            ->assertOk()
            ->assertJsonPath('status', 'ready');
    }

    /**
     * @return array{access_token: string, tid: ?string}
     */
    private function login(string $email): array
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => $email,
            'password' => 'Password1!',
        ])->assertOk()->json();
    }
}
