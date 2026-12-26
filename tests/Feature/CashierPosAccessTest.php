<?php

use App\Models\Core\Authorization\Models\BranchRoleAssignment;
use App\Models\Core\Authorization\Models\Permission;
use App\Models\Core\Authorization\Models\TenantRole;
use App\Models\Core\Organization\Models\Branch;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Core\Tenancy\Models\TenantMembership;
use App\Models\Modules\Platform\Models\Plan;
use App\Models\Modules\Subscription\Models\Subscription;
use App\Models\User;
use App\Modules\Inventory\Actions\SeedInventoryDemoData;
use Inertia\Testing\AssertableInertia;

function createCashierAccessFixture(array $branchPermissions, array $entitlements = ['inventory.basic' => true, 'point_of_sales.checkout' => true], string $tenantStatus = 'active', string $membershipStatus = 'active'): array
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $tenant = Tenant::factory()->create(['status' => $tenantStatus]);
    $branch = Branch::factory()->for($tenant)->create(['status' => 'active']);
    $membership = TenantMembership::factory()->for($tenant)->for($user)->create(['status' => $membershipStatus]);

    $role = TenantRole::factory()->for($tenant)->branchScoped()->create(['slug' => 'cashier', 'status' => 'active']);
    foreach ($branchPermissions as $code) {
        $permission = Permission::query()->where('code', $code)->where('scope', 'branch')->firstOrFail();
        $role->permissions()->attach($permission->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role_scope' => 'branch',
        ]);
    }

    BranchRoleAssignment::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'tenant_membership_id' => $membership->getKey(),
        'branch_id' => $branch->getKey(),
        'tenant_role_id' => $role->getKey(),
    ]);

    $plan = Plan::query()->create(['name' => 'POS Plan', 'slug' => 'pos-plan-'.uniqid(), 'status' => 'active']);
    $version = $plan->versions()->create([
        'version' => 1,
        'status' => 'published',
        'display_name' => 'POS Plan',
        'description' => 'Cashier access test fixture',
        'monthly_price_idr' => 100000,
        'yearly_price_idr' => 1000000,
        'module_codes' => array_values(array_filter([
            ($entitlements['inventory.basic'] ?? false) ? 'inventory' : null,
            ($entitlements['point_of_sales.checkout'] ?? false) ? 'point_of_sales' : null,
        ])),
        'entitlements' => $entitlements,
        'limits' => [],
        'trial_days' => 0,
        'sort_order' => 0,
        'is_featured' => false,
        'cta_label' => 'Pilih',
    ]);

    Subscription::query()->create([
        'tenant_id' => $tenant->getKey(),
        'plan_version_id' => $version->getKey(),
        'created_by_user_id' => $user->getKey(),
        'status' => 'active',
        'billing_interval' => 'monthly',
        'amount_idr' => 100000,
        'currency' => 'IDR',
        'plan_snapshot' => [
            'module_codes' => $version->module_codes,
            'entitlements' => $entitlements,
            'limits' => [],
        ],
        'current_period_started_at' => now(),
        'current_period_ends_at' => now()->addMonth(),
    ]);

    return compact('user', 'tenant', 'branch', 'membership');
}

test('active cashier with POS permission and entitlement sees POS navigation and can open checkout on a real HTTP request', function () {
    $fixture = createCashierAccessFixture(['dashboard.read', 'pos.read', 'pos.shifts.open', 'pos.shifts.close', 'pos.checkout']);

    $this->actingAs($fixture['user'])
        ->get(route('tenant.branches.dashboard', [
            'tenant' => $fixture['tenant']->slug,
            'branch' => $fixture['branch']->slug,
        ]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('navigation.groups.0.title', 'Outlet')
            ->where('navigation.groups.0.items', function ($items): bool {
                $keys = collect($items)->pluck('iconKey')->all();

                return in_array('pos', $keys, true)
                    && in_array('sales', $keys, true)
                    && in_array('shifts', $keys, true)
                    && ! in_array('billing', $keys, true)
                    && ! in_array('plans', $keys, true);
            }));

    $this->actingAs($fixture['user'])
        ->get(route('tenant.branches.pos.index', [
            'tenant' => $fixture['tenant']->slug,
            'branch' => $fixture['branch']->slug,
        ]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('pos/Terminal'));
});

test('cashier without point_of_sales.checkout entitlement does not see POS navigation and is denied direct URL', function () {
    $fixture = createCashierAccessFixture(
        ['dashboard.read', 'pos.read', 'pos.shifts.open', 'pos.checkout'],
        ['inventory.basic' => true],
    );

    $this->actingAs($fixture['user'])
        ->get(route('tenant.branches.dashboard', [
            'tenant' => $fixture['tenant']->slug,
            'branch' => $fixture['branch']->slug,
        ]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('navigation.groups.0.items', fn ($items): bool => ! collect($items)->pluck('iconKey')->contains('pos')));

    $this->actingAs($fixture['user'])
        ->get(route('tenant.branches.pos.index', [
            'tenant' => $fixture['tenant']->slug,
            'branch' => $fixture['branch']->slug,
        ]))
        ->assertForbidden();
});

test('cashier without pos.read permission does not see POS navigation and is denied direct checkout access', function () {
    $fixture = createCashierAccessFixture(['dashboard.read']);

    $this->actingAs($fixture['user'])
        ->get(route('tenant.branches.dashboard', [
            'tenant' => $fixture['tenant']->slug,
            'branch' => $fixture['branch']->slug,
        ]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('navigation.groups.0.items', fn ($items): bool => ! collect($items)->pluck('iconKey')->contains('pos')));

    $this->actingAs($fixture['user'])
        ->get(route('tenant.branches.pos.index', [
            'tenant' => $fixture['tenant']->slug,
            'branch' => $fixture['branch']->slug,
        ]))
        ->assertForbidden();
});

test('inactive membership, pending tenant, suspended tenant, unassigned branch, and cross-tenant branch deny POS access', function () {
    $inactive = createCashierAccessFixture(['pos.read', 'pos.checkout'], membershipStatus: 'suspended');
    $pending = createCashierAccessFixture(['pos.read', 'pos.checkout'], tenantStatus: 'pending');
    $suspended = createCashierAccessFixture(['pos.read', 'pos.checkout'], tenantStatus: 'suspended');
    $active = createCashierAccessFixture(['pos.read', 'pos.checkout']);
    $unassignedBranch = Branch::factory()->for($active['tenant'])->create(['status' => 'active']);
    $otherTenant = Tenant::factory()->create(['status' => 'active']);
    $otherBranch = Branch::factory()->for($otherTenant)->create(['status' => 'active']);

    $this->actingAs($inactive['user'])->get(route('tenant.branches.pos.index', ['tenant' => $inactive['tenant']->slug, 'branch' => $inactive['branch']->slug]))->assertNotFound();
    $this->actingAs($pending['user'])->get(route('tenant.branches.pos.index', ['tenant' => $pending['tenant']->slug, 'branch' => $pending['branch']->slug]))->assertNotFound();
    $this->actingAs($suspended['user'])->get(route('tenant.branches.pos.index', ['tenant' => $suspended['tenant']->slug, 'branch' => $suspended['branch']->slug]))->assertNotFound();
    $this->actingAs($active['user'])->get(route('tenant.branches.pos.index', ['tenant' => $active['tenant']->slug, 'branch' => $unassignedBranch->slug]))->assertNotFound();
    $this->actingAs($active['user'])->get(route('tenant.branches.pos.index', ['tenant' => $active['tenant']->slug, 'branch' => $otherBranch->slug]))->assertNotFound();
});

test('demo seeder upgrades a stale gotaro-demo-internal subscription snapshot to include POS checkout entitlement', function () {
    $owner = User::factory()->create(['email_verified_at' => now()]);
    $seeded = app(SeedInventoryDemoData::class)->handle($owner);
    $subscription = Subscription::query()->where('tenant_id', $seeded['tenant']->getKey())->firstOrFail();

    // Simulate the stale snapshot found in the local demo database
    $subscription->forceFill([
        'plan_snapshot' => [
            'plan_version_id' => $subscription->plan_version_id,
            'module_codes' => ['inventory'],
            'entitlements' => ['inventory.basic' => true],
            'limits' => ['inventory.warehouses_limit' => 1],
        ],
    ])->save();

    app(SeedInventoryDemoData::class)->handle($owner);

    $refreshed = $subscription->fresh();
    expect($refreshed->plan_snapshot['module_codes'])->toContain('inventory', 'point_of_sales')
        ->and($refreshed->plan_snapshot['entitlements']['point_of_sales.checkout'])->toBeTrue();
});
