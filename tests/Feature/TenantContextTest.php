<?php

use App\Concerns\BelongsToTenant;
use App\Core\Tenancy\TenantContext;
use App\Models\Core\Authorization\Models\BranchRoleAssignment;
use App\Models\Core\Authorization\Models\Permission;
use App\Models\Core\Authorization\Models\TenantRole;
use App\Models\Core\Authorization\Models\TenantRoleAssignment;
use App\Models\Core\Organization\Models\Branch;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Core\Tenancy\Models\TenantMembership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia;

final class TenantOwnedBranchForTest extends Branch
{
    protected $table = 'branches';

    use BelongsToTenant;
}

function createActiveTenantMembership(User $user, Tenant $tenant, string $status = 'active'): TenantMembership
{
    return TenantMembership::factory()->for($tenant)->for($user)->create(['status' => $status]);
}

function signInVerifiedUser(User $user): void
{
    $user->forceFill(['email_verified_at' => now()])->save();
    Auth::login($user);
}

function addTenantRolePermission(TenantRole $role, string $code, string $scope): Permission
{
    $permission = Permission::query()->firstOrCreate(
        ['code' => $code],
        ['scope' => $scope, 'name' => $code],
    );

    expect($permission->scope)->toBe($scope);

    $role->permissions()->attach($permission->id, [
        'tenant_id' => $role->tenant_id,
        'role_scope' => $scope,
    ]);

    return $permission;
}

test('tenant context rejects inactive tenants and memberships for another authenticated user', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $membership = createActiveTenantMembership($user, $tenant);
    $context = app(TenantContext::class);

    expect(fn () => $context->resolveTenant($tenant, $membership, $otherUser))
        ->toThrow(AuthorizationException::class);

    $inactiveTenant = Tenant::factory()->suspended()->create();
    $inactiveMembership = createActiveTenantMembership($user, $inactiveTenant);

    expect(fn () => $context->resolveTenant($inactiveTenant, $inactiveMembership, $user))
        ->toThrow(AuthorizationException::class)
        ->and($context->tenantId())->toBeNull();
});

test('active members resolve a tenant dashboard and receive only safe tenant context', function () {
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create(['name' => 'Tenant Alpha', 'slug' => 'tenant-alpha']);
    createActiveTenantMembership($user, $tenant);
    signInVerifiedUser($user);

    $this->get(route('tenant.dashboard', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Dashboard')
            ->where('tenantContext.tenant.slug', 'tenant-alpha')
            ->where('tenantContext.tenant.name', 'Tenant Alpha')
            ->where('tenantContext.branch', null));
});

test('unknown and inactive tenants are rejected without exposing tenant records', function () {
    $user = User::factory()->create();
    signInVerifiedUser($user);
    $inactiveTenant = Tenant::factory()->suspended()->create(['slug' => 'inactive-tenant']);
    createActiveTenantMembership($user, $inactiveTenant);

    $this->get(route('tenant.dashboard', ['tenant' => 'missing-tenant']))->assertNotFound();
    $this->get(route('tenant.dashboard', ['tenant' => $inactiveTenant->slug]))->assertNotFound();
});

test('users without active membership cannot resolve a tenant', function () {
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();
    createActiveTenantMembership($user, $tenant, 'suspended');
    signInVerifiedUser($user);

    $this->get(route('tenant.dashboard', ['tenant' => $tenant->slug]))->assertNotFound();
});

test('members can switch between authorized tenants and the previous branch context is cleared', function () {
    $user = User::factory()->create();
    $firstTenant = Tenant::factory()->create(['slug' => 'tenant-alpha']);
    $secondTenant = Tenant::factory()->create(['slug' => 'tenant-beta']);
    $firstMembership = createActiveTenantMembership($user, $firstTenant);
    $secondMembership = createActiveTenantMembership($user, $secondTenant);
    $firstBranch = Branch::factory()->for($firstTenant)->create(['slug' => 'alpha-branch']);
    $firstRole = TenantRole::factory()->for($firstTenant)->branchScoped()->create();
    addTenantRolePermission($firstRole, 'dashboard.read', 'branch');
    BranchRoleAssignment::factory()->create([
        'tenant_id' => $firstTenant->id,
        'tenant_membership_id' => $firstMembership->id,
        'branch_id' => $firstBranch->id,
        'tenant_role_id' => $firstRole->id,
    ]);
    signInVerifiedUser($user);

    $this->get(route('tenant.branches.dashboard', [
        'tenant' => $firstTenant->slug,
        'branch' => $firstBranch->slug,
    ]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('tenantContext.branch.slug', 'alpha-branch'));

    $this->get(route('tenant.dashboard', ['tenant' => $secondTenant->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tenantContext.tenant.slug', 'tenant-beta')
            ->where('tenantContext.branch', null));

    expect($secondMembership->fresh()->tenant_id)->toBe($secondTenant->id);
});

test('tenant switching to a tenant without active membership is rejected', function () {
    $user = User::factory()->create();
    $memberTenant = Tenant::factory()->create();
    $otherTenant = Tenant::factory()->create();
    createActiveTenantMembership($user, $memberTenant);
    signInVerifiedUser($user);

    $this->get(route('tenant.dashboard', ['tenant' => $memberTenant->slug]))->assertOk();
    $this->get(route('tenant.dashboard', ['tenant' => $otherTenant->slug]))->assertNotFound();
});

test('branch routes require an active branch assigned to the current membership', function () {
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $membership = createActiveTenantMembership($user, $tenant);
    $branch = Branch::factory()->for($tenant)->create(['slug' => 'assigned-branch']);
    $role = TenantRole::factory()->for($tenant)->branchScoped()->create();
    addTenantRolePermission($role, 'dashboard.read', 'branch');
    BranchRoleAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'tenant_membership_id' => $membership->id,
        'branch_id' => $branch->id,
        'tenant_role_id' => $role->id,
    ]);
    $unassignedBranch = Branch::factory()->for($tenant)->create(['slug' => 'unassigned-branch']);
    $inactiveBranch = Branch::factory()->inactive()->for($tenant)->create(['slug' => 'inactive-branch']);
    signInVerifiedUser($user);

    $this->get(route('tenant.branches.dashboard', [
        'tenant' => $tenant->slug,
        'branch' => $branch->slug,
    ]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('tenantContext.branch.slug', 'assigned-branch'));

    $this->get(route('tenant.branches.dashboard', [
        'tenant' => $tenant->slug,
        'branch' => $unassignedBranch->slug,
    ]))->assertNotFound();

    $this->get(route('tenant.branches.dashboard', [
        'tenant' => $tenant->slug,
        'branch' => $inactiveBranch->slug,
    ]))->assertNotFound();
});

test('a branch owned by another tenant cannot be resolved under the active tenant path', function () {
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $otherTenant = Tenant::factory()->create();
    createActiveTenantMembership($user, $tenant);
    $otherBranch = Branch::factory()->for($otherTenant)->create(['slug' => 'foreign-branch']);
    signInVerifiedUser($user);

    $this->get(route('tenant.branches.dashboard', [
        'tenant' => $tenant->slug,
        'branch' => $otherBranch->slug,
    ]))->assertNotFound();
});

test('tenant permissions are granted by any active tenant role without crossing tenant boundaries', function () {
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $otherTenant = Tenant::factory()->create();
    $membership = createActiveTenantMembership($user, $tenant);
    $otherMembership = createActiveTenantMembership($user, $otherTenant);
    $roleWithoutPermission = TenantRole::factory()->for($tenant)->tenantScoped()->create();
    $roleWithPermission = TenantRole::factory()->for($tenant)->tenantScoped()->create();
    $otherRole = TenantRole::factory()->for($otherTenant)->tenantScoped()->create();
    $inactiveRole = TenantRole::factory()->for($tenant)->tenantScoped()->create(['status' => 'inactive']);

    TenantRoleAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'tenant_membership_id' => $membership->id,
        'tenant_role_id' => $roleWithoutPermission->id,
    ]);
    TenantRoleAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'tenant_membership_id' => $membership->id,
        'tenant_role_id' => $roleWithPermission->id,
    ]);
    TenantRoleAssignment::factory()->create([
        'tenant_id' => $otherTenant->id,
        'tenant_membership_id' => $otherMembership->id,
        'tenant_role_id' => $otherRole->id,
    ]);
    TenantRoleAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'tenant_membership_id' => $membership->id,
        'tenant_role_id' => $inactiveRole->id,
    ]);
    addTenantRolePermission($otherRole, 'tenant.report.view', 'tenant');
    addTenantRolePermission($inactiveRole, 'tenant.report.view', 'tenant');
    $context = app(TenantContext::class);
    $context->resolveTenant($tenant, $membership, $user);

    expect(Gate::forUser($user)->allows('tenant.permission', 'tenant.report.view'))->toBeFalse();

    addTenantRolePermission($roleWithPermission, 'tenant.report.view', 'tenant');

    expect(Gate::forUser($user)->allows('tenant.permission', 'tenant.report.view'))->toBeTrue()
        ->and(Gate::forUser($user)->allows('tenant.permission', 'tenant.unknown'))->toBeFalse();
});

test('branch permissions apply only to the active assigned branch', function () {
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $membership = createActiveTenantMembership($user, $tenant);
    $firstBranch = Branch::factory()->for($tenant)->create();
    $secondBranch = Branch::factory()->for($tenant)->create();
    $role = TenantRole::factory()->for($tenant)->branchScoped()->create();
    BranchRoleAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'tenant_membership_id' => $membership->id,
        'branch_id' => $firstBranch->id,
        'tenant_role_id' => $role->id,
    ]);
    addTenantRolePermission($role, 'branch.sales.view', 'branch');
    $context = app(TenantContext::class);
    $context->resolveTenant($tenant, $membership, $user);

    expect(Gate::forUser($user)->allows('tenant.permission', 'branch.sales.view'))->toBeFalse();

    $context->resolveBranch($firstBranch);

    expect(Gate::forUser($user)->allows('tenant.permission', 'branch.sales.view'))->toBeTrue();

    expect(fn () => $context->resolveBranch($secondBranch))->toThrow(AuthorizationException::class)
        ->and($context->branch())->toBeNull()
        ->and(Gate::forUser($user)->allows('tenant.permission', 'branch.sales.view'))->toBeFalse();
});

test('tenant-owned model queries fail closed and writes enforce the active tenant', function () {
    $user = User::factory()->create();
    $firstTenant = Tenant::factory()->create();
    $secondTenant = Tenant::factory()->create();
    $firstMembership = createActiveTenantMembership($user, $firstTenant);
    $secondMembership = createActiveTenantMembership($user, $secondTenant);
    $context = app(TenantContext::class);
    $context->resolveTenant($firstTenant, $firstMembership, $user);

    $firstRecord = TenantOwnedBranchForTest::query()->create([
        'name' => 'Tenant A Branch',
        'code' => 'A-01',
        'slug' => 'tenant-a-branch',
        'status' => 'active',
    ]);

    expect($firstRecord->tenant_id)->toBe($firstTenant->id)
        ->and(TenantOwnedBranchForTest::query()->count())->toBe(1);

    expect(fn () => TenantOwnedBranchForTest::query()->create([
        'tenant_id' => $secondTenant->id,
        'name' => 'Forged Branch',
        'code' => 'A-02',
        'slug' => 'forged-branch',
        'status' => 'active',
    ]))->toThrow(AuthorizationException::class);

    $context->resolveTenant($secondTenant, $secondMembership, $user);

    expect(TenantOwnedBranchForTest::query()->count())->toBe(0);
    $firstRecord->name = 'Cross Tenant Update';
    expect(fn () => $firstRecord->save())->toThrow(AuthorizationException::class);
    expect(fn () => $firstRecord->delete())->toThrow(AuthorizationException::class);

    $context->clear();
    expect(TenantOwnedBranchForTest::query()->count())->toBe(0);
});
