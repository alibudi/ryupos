<?php

use App\Core\Tenancy\Actions\OnboardTenantWorkspace;
use App\Core\Tenancy\TenantContext;
use App\Models\Core\Authorization\Models\BranchRoleAssignment;
use App\Models\Core\Authorization\Models\Permission;
use App\Models\Core\Authorization\Models\TenantRole;
use App\Models\Core\Authorization\Models\TenantRoleAssignment;
use App\Models\Core\Organization\Models\Branch;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Core\Tenancy\Models\TenantMembership;
use App\Models\Core\Tenancy\Models\TenantOnboardingRequest;
use App\Models\Modules\Platform\Models\Plan;
use App\Models\Modules\Platform\Models\PlanVersion;
use App\Models\Modules\Platform\Models\PlatformAdministrator;
use App\Models\Modules\Subscription\Models\Subscription;
use App\Models\Modules\Subscription\Models\SubscriptionInvoice;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia;

function onboardingPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Kopi Nusantara',
        'slug' => 'kopi-nusantara',
        'branch_name' => 'Cabang Utama',
        'branch_code' => 'HO-01',
        'idempotency_key' => 'onboard-key-0001',
    ], $overrides);
}

function createOnboardingPlanVersion(array $overrides = []): PlanVersion
{
    $plan = Plan::query()->create([
        'name' => 'Starter Onboarding',
        'slug' => 'starter-onboarding-'.uniqid(),
        'status' => 'active',
    ]);

    return $plan->versions()->create(array_merge([
        'version' => 1,
        'status' => 'published',
        'display_name' => 'Starter Onboarding',
        'description' => 'Onboarding test plan',
        'monthly_price_idr' => 100000,
        'yearly_price_idr' => 1000000,
        'module_codes' => ['inventory', 'point_of_sales'],
        'entitlements' => ['inventory.basic' => true, 'point_of_sales.checkout' => true],
        'limits' => ['inventory.outlets_limit' => 1],
        'trial_days' => 14,
        'sort_order' => 0,
        'is_featured' => false,
        'cta_label' => 'Pilih paket',
        'published_at' => now(),
        'sellable_at' => now(),
    ], $overrides));
}

test('verified user can view the onboarding page and create a pending workspace with atomic owner bootstrap', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($user)
        ->get(route('onboarding.create'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('onboarding/Create'));

    $response = $this->actingAs($user)
        ->post(route('onboarding.store'), onboardingPayload());

    $tenant = Tenant::query()->where('slug', 'kopi-nusantara')->firstOrFail();
    $branch = Branch::query()->where('tenant_id', $tenant->getKey())->firstOrFail();
    $membership = TenantMembership::query()
        ->where('tenant_id', $tenant->getKey())
        ->where('user_id', $user->getKey())
        ->firstOrFail();

    $response->assertRedirect(route('tenant.billing.show', ['tenant' => $tenant->slug]));

    expect($tenant->name)->toBe('Kopi Nusantara')
        ->and($tenant->status)->toBe('pending')
        ->and($branch->name)->toBe('Cabang Utama')
        ->and($branch->code)->toBe('HO-01')
        ->and($branch->status)->toBe('active')
        ->and($branch->tenant_id)->toBe($tenant->getKey())
        ->and($membership->status)->toBe('active')
        ->and(PlatformAdministrator::query()->where('user_id', $user->getKey())->exists())->toBeFalse()
        ->and(Gate::forUser($user)->allows('platform.admin'))->toBeFalse();

    $tenantOwnerRole = TenantRole::query()
        ->where('tenant_id', $tenant->getKey())
        ->where('scope', 'tenant')
        ->where('slug', 'owner')
        ->where('is_system', true)
        ->firstOrFail();

    $branchOwnerRole = TenantRole::query()
        ->where('tenant_id', $tenant->getKey())
        ->where('scope', 'branch')
        ->where('slug', 'owner')
        ->where('is_system', true)
        ->firstOrFail();

    expect(TenantRoleAssignment::query()
        ->where('tenant_id', $tenant->getKey())
        ->where('tenant_membership_id', $membership->getKey())
        ->where('role_scope', 'tenant')
        ->where('tenant_role_id', $tenantOwnerRole->getKey())
        ->exists())->toBeTrue();

    expect(BranchRoleAssignment::query()
        ->where('tenant_id', $tenant->getKey())
        ->where('tenant_membership_id', $membership->getKey())
        ->where('branch_id', $branch->getKey())
        ->where('role_scope', 'branch')
        ->where('tenant_role_id', $branchOwnerRole->getKey())
        ->exists())->toBeTrue();

    expect($tenantOwnerRole->permissions()->pluck('code')->all())
        ->toContain('subscription.billing.manage', 'inventory.read', 'inventory.products.manage');

    expect($branchOwnerRole->permissions()->pluck('code')->all())
        ->toContain('dashboard.read', 'pos.read', 'pos.checkout');

    expect(TenantOnboardingRequest::query()
        ->where('user_id', $user->getKey())
        ->where('idempotency_key', 'onboard-key-0001')
        ->where('tenant_id', $tenant->getKey())
        ->where('branch_id', $branch->getKey())
        ->where('status', 'completed')
        ->exists())->toBeTrue();
});

test('guests and unverified users are denied onboarding and no records are created', function () {
    $this->get(route('onboarding.create'))->assertRedirect(route('login'));
    $this->post(route('onboarding.store'), onboardingPayload())->assertRedirect(route('login'));

    $unverified = User::factory()->unverified()->create();

    $this->actingAs($unverified)
        ->get(route('onboarding.create'))
        ->assertRedirect(route('verification.notice'));

    $this->actingAs($unverified)
        ->post(route('onboarding.store'), onboardingPayload())
        ->assertRedirect(route('verification.notice'));

    expect(Tenant::query()->count())->toBe(0)
        ->and(Branch::query()->count())->toBe(0)
        ->and(TenantMembership::query()->count())->toBe(0)
        ->and(TenantOnboardingRequest::query()->count())->toBe(0);
});

test('invalid onboarding input creates no records', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($user)
        ->from(route('onboarding.create'))
        ->post(route('onboarding.store'), [
            'name' => 'A',
            'slug' => 'Invalid Slug!',
            'branch_name' => '',
            'branch_code' => 'bad code',
            'idempotency_key' => 'short',
        ])
        ->assertRedirect(route('onboarding.create'))
        ->assertSessionHasErrors(['name', 'slug', 'branch_name', 'branch_code', 'idempotency_key']);

    expect(Tenant::query()->count())->toBe(0)
        ->and(Branch::query()->count())->toBe(0)
        ->and(TenantMembership::query()->count())->toBe(0)
        ->and(TenantOnboardingRequest::query()->count())->toBe(0);
});

test('forged client privilege fields cannot escalate ownership, status, roles or platform access', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $otherUser = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($user)
        ->postJson(route('onboarding.store'), onboardingPayload([
            'owner_user_id' => $otherUser->getKey(),
            'user_id' => $otherUser->getKey(),
            'status' => 'active',
            'tenant_status' => 'active',
            'membership_status' => 'suspended',
            'is_platform_admin' => true,
            'platform_admin' => true,
            'role_id' => 999999,
            'permissions' => ['*'],
            'subscription_status' => 'active',
        ]))
        ->assertCreated()
        ->assertJsonPath('tenant.status', 'pending')
        ->assertJsonPath('replayed', false);

    $tenant = Tenant::query()->where('slug', 'kopi-nusantara')->firstOrFail();

    expect($tenant->status)->toBe('pending')
        ->and(TenantMembership::query()->where('tenant_id', $tenant->getKey())->where('user_id', $user->getKey())->value('status'))->toBe('active')
        ->and(TenantMembership::query()->where('tenant_id', $tenant->getKey())->where('user_id', $otherUser->getKey())->exists())->toBeFalse()
        ->and(PlatformAdministrator::query()->where('user_id', $user->getKey())->exists())->toBeFalse()
        ->and(Subscription::query()->where('tenant_id', $tenant->getKey())->exists())->toBeFalse();
});

test('onboarding rolls back completely if required permission catalog entry is missing', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    Permission::query()->where('code', 'pos.reports.read')->delete();

    expect(fn () => app(OnboardTenantWorkspace::class)->handle(
        actor: $user,
        name: 'Rollback Cafe',
        slug: 'rollback-cafe',
        branchName: 'Cabang Pertama',
        branchCode: 'RB-01',
        idempotencyKey: 'rollback-key-0001',
    ))->toThrow(RuntimeException::class);

    expect(Tenant::query()->where('slug', 'rollback-cafe')->exists())->toBeFalse()
        ->and(Branch::query()->count())->toBe(0)
        ->and(TenantMembership::query()->count())->toBe(0)
        ->and(TenantRole::query()->count())->toBe(0)
        ->and(TenantOnboardingRequest::query()->count())->toBe(0);
});

test('same user with same idempotency key and payload replays original workspace without duplicates', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $payload = onboardingPayload();

    $first = $this->actingAs($user)
        ->postJson(route('onboarding.store'), $payload)
        ->assertCreated()
        ->assertJsonPath('replayed', false);

    $second = $this->actingAs($user)
        ->postJson(route('onboarding.store'), $payload)
        ->assertOk()
        ->assertJsonPath('replayed', true)
        ->assertJsonPath('tenant.slug', $first->json('tenant.slug'))
        ->assertJsonPath('branch.code', $first->json('branch.code'));

    expect(Tenant::query()->count())->toBe(1)
        ->and(Branch::query()->count())->toBe(1)
        ->and(TenantMembership::query()->count())->toBe(1)
        ->and(TenantOnboardingRequest::query()->count())->toBe(1)
        ->and($second->json('redirect_url'))->toBe($first->json('redirect_url'));
});

test('same idempotency key with conflicting payload is rejected with 409', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($user)
        ->postJson(route('onboarding.store'), onboardingPayload())
        ->assertCreated();

    $this->actingAs($user)
        ->postJson(route('onboarding.store'), onboardingPayload([
            'name' => 'Different Workspace',
            'slug' => 'different-workspace',
        ]))
        ->assertStatus(409);

    expect(Tenant::query()->count())->toBe(1)
        ->and(Tenant::query()->where('slug', 'different-workspace')->exists())->toBeFalse();
});

test('idempotency results are isolated per user and new keys create additional workspaces', function () {
    $firstUser = User::factory()->create(['email_verified_at' => now()]);
    $secondUser = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($firstUser)
        ->postJson(route('onboarding.store'), onboardingPayload([
            'idempotency_key' => 'shared-key-value-1',
        ]))
        ->assertCreated()
        ->assertJsonPath('tenant.slug', 'kopi-nusantara');

    $this->actingAs($secondUser)
        ->postJson(route('onboarding.store'), onboardingPayload([
            'name' => 'Toko Kedua',
            'slug' => 'toko-kedua',
            'idempotency_key' => 'shared-key-value-1',
        ]))
        ->assertCreated()
        ->assertJsonPath('replayed', false)
        ->assertJsonPath('tenant.slug', 'toko-kedua');

    $this->actingAs($firstUser)
        ->postJson(route('onboarding.store'), onboardingPayload([
            'name' => 'Kopi Nusantara Dua',
            'slug' => 'kopi-nusantara-dua',
            'branch_name' => 'Cabang Kedua',
            'branch_code' => 'CB-02',
            'idempotency_key' => 'new-key-value-2',
        ]))
        ->assertCreated()
        ->assertJsonPath('tenant.slug', 'kopi-nusantara-dua');

    expect(Tenant::query()->count())->toBe(3)
        ->and(TenantMembership::query()->where('user_id', $firstUser->getKey())->count())->toBe(2)
        ->and(TenantMembership::query()->where('user_id', $secondUser->getKey())->count())->toBe(1);
});

test('pending owner can access only explicitly allowlisted billing routes and cannot access operational routes', function () {
    $owner = User::factory()->create(['email_verified_at' => now()]);
    $planVersion = createOnboardingPlanVersion();

    $result = app(OnboardTenantWorkspace::class)->handle(
        actor: $owner,
        name: 'Pending Cafe',
        slug: 'pending-cafe',
        branchName: 'Cabang Utama',
        branchCode: 'PC-01',
        idempotencyKey: 'pending-owner-key-1',
    );
    $tenant = $result['tenant'];
    $branch = $result['branch'];

    // Allowlisted billing read
    $this->actingAs($owner)
        ->get(route('tenant.billing.show', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('subscription/Show')
            ->where('tenant.status', 'pending')
            ->where('navigation.contextLabel', 'Owner · Menunggu aktivasi')
            ->has('navigation.groups.0.items', 1)
            ->where('navigation.groups.0.items.0.iconKey', 'billing'));

    // Allowlisted checkout invoice creation (tenant stays pending until FND-03A.1)
    $this->actingAs($owner)
        ->post(route('tenant.billing.checkout', ['tenant' => $tenant->slug]), [
            'plan_version_id' => $planVersion->getKey(),
            'billing_interval' => 'monthly',
            'idempotency_key' => 'pending-checkout-1',
        ])
        ->assertRedirect(route('tenant.billing.show', ['tenant' => $tenant->slug]));

    $invoice = SubscriptionInvoice::query()->where('tenant_id', $tenant->getKey())->firstOrFail();

    // Allowlisted invoice detail
    $this->actingAs($owner)
        ->get(route('tenant.billing.invoices.show', [
            'tenant' => $tenant->slug,
            'invoiceNumber' => $invoice->invoice_number,
        ]))
        ->assertOk();

    // Tenant must still be pending (activation handshake belongs to FND-03A.1)
    expect($tenant->fresh()->status)->toBe('pending');

    // Operational and non-allowlisted routes must remain denied (404)
    $this->actingAs($owner)->get(route('tenant.dashboard', ['tenant' => $tenant->slug]))->assertNotFound();
    $this->actingAs($owner)->get(route('tenant.inventory.dashboard', ['tenant' => $tenant->slug]))->assertNotFound();
    $this->actingAs($owner)->post(route('tenant.billing.cancel', ['tenant' => $tenant->slug]), ['reason' => 'test'])->assertNotFound();
    $this->actingAs($owner)->get(route('tenant.branches.dashboard', ['tenant' => $tenant->slug, 'branch' => $branch->slug]))->assertNotFound();
    $this->actingAs($owner)->get(route('tenant.branches.inventory.index', ['tenant' => $tenant->slug, 'branch' => $branch->slug]))->assertNotFound();
    $this->actingAs($owner)->get(route('tenant.branches.inventory.reports.index', ['tenant' => $tenant->slug, 'branch' => $branch->slug]))->assertNotFound();
    $this->actingAs($owner)->get(route('tenant.branches.pos.index', ['tenant' => $tenant->slug, 'branch' => $branch->slug]))->assertNotFound();
    $this->actingAs($owner)->get(route('tenant.branches.pos.reports.index', ['tenant' => $tenant->slug, 'branch' => $branch->slug]))->assertNotFound();

    // Direct branch context resolution must fail closed in pending mode
    $context = app(TenantContext::class);
    $context->resolvePendingTenant($tenant, $result['membership'], $owner);
    expect($context->isPendingOnboarding())->toBeTrue()
        ->and($context->canAccessBranch($branch))->toBeFalse();
});

test('pending non-owner, cross-tenant user, inactive member, and suspended tenant owner are denied', function () {
    $owner = User::factory()->create(['email_verified_at' => now()]);
    $nonOwner = User::factory()->create(['email_verified_at' => now()]);
    $outsider = User::factory()->create(['email_verified_at' => now()]);

    $result = app(OnboardTenantWorkspace::class)->handle(
        actor: $owner,
        name: 'Restricted Pending',
        slug: 'restricted-pending',
        branchName: 'Cabang Utama',
        branchCode: 'RP-01',
        idempotencyKey: 'restricted-key-01',
    );
    $tenant = $result['tenant'];

    // Non-owner active member with billing permission but NOT system owner role
    $nonOwnerMembership = TenantMembership::factory()->for($tenant)->for($nonOwner)->create(['status' => 'active']);
    $customRole = TenantRole::factory()->for($tenant)->tenantScoped()->create(['slug' => 'billing-clerk', 'is_system' => false]);
    $billingPermission = Permission::query()->where('code', 'subscription.billing.manage')->firstOrFail();
    $customRole->permissions()->attach($billingPermission->getKey(), [
        'tenant_id' => $tenant->getKey(),
        'role_scope' => 'tenant',
    ]);
    TenantRoleAssignment::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'tenant_membership_id' => $nonOwnerMembership->getKey(),
        'tenant_role_id' => $customRole->getKey(),
    ]);

    $this->actingAs($nonOwner)
        ->get(route('tenant.billing.show', ['tenant' => $tenant->slug]))
        ->assertNotFound();

    $this->actingAs($outsider)
        ->get(route('tenant.billing.show', ['tenant' => $tenant->slug]))
        ->assertNotFound();

    // Inactive owner membership is denied
    $result['membership']->forceFill(['status' => 'suspended'])->save();
    $this->actingAs($owner)
        ->get(route('tenant.billing.show', ['tenant' => $tenant->slug]))
        ->assertNotFound();

    // Reactivate membership but suspend tenant -> must still be denied (no pending bypass!)
    $result['membership']->forceFill(['status' => 'active'])->save();
    $tenant->forceFill(['status' => 'suspended'])->save();
    $this->actingAs($owner)
        ->get(route('tenant.billing.show', ['tenant' => $tenant->slug]))
        ->assertNotFound();
});

test('duplicate slug with a new idempotency key returns a validation error without creating partial records', function () {
    $firstUser = User::factory()->create(['email_verified_at' => now()]);
    $secondUser = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($firstUser)
        ->postJson(route('onboarding.store'), onboardingPayload(['idempotency_key' => 'slug-key-1']))
        ->assertCreated();

    $this->actingAs($secondUser)
        ->postJson(route('onboarding.store'), onboardingPayload(['idempotency_key' => 'slug-key-2']))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['slug']);

    expect(Tenant::query()->count())->toBe(1)
        ->and(Branch::query()->count())->toBe(1)
        ->and(TenantMembership::query()->count())->toBe(1)
        ->and(TenantOnboardingRequest::query()->count())->toBe(1);
});
