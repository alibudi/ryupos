<?php

use App\Models\Core\Authorization\Models\BranchRoleAssignment;
use App\Models\Core\Authorization\Models\Permission;
use App\Models\Core\Authorization\Models\TenantRole;
use App\Models\Core\Authorization\Models\TenantRoleAssignment;
use App\Models\Core\Organization\Models\Branch;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Core\Tenancy\Models\TenantMembership;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('core schema exists in the dedicated test database', function () {
    expect(DB::connection()->getDatabaseName())->toBe('ryupos_test');

    foreach ([
        'tenants',
        'branches',
        'tenant_memberships',
        'permissions',
        'tenant_roles',
        'tenant_role_permissions',
        'tenant_role_assignments',
        'branch_role_assignments',
    ] as $table) {
        expect(Schema::hasTable($table))->toBeTrue();
    }
});

test('tenant slugs and branch codes and slugs are unique in their tenant', function () {
    $tenant = Tenant::factory()->create();
    $otherTenant = Tenant::factory()->create();

    expect(fn () => Tenant::factory()->create(['slug' => $tenant->slug]))
        ->toThrow(QueryException::class);

    $branch = Branch::factory()->for($tenant)->create([
        'code' => 'JKT',
        'slug' => 'jakarta',
    ]);

    expect($branch->tenant->is($tenant))->toBeTrue();
    expect(fn () => Branch::factory()->for($tenant)->create(['code' => 'JKT']))
        ->toThrow(QueryException::class);
    expect(fn () => Branch::factory()->for($tenant)->create(['slug' => 'jakarta']))
        ->toThrow(QueryException::class);

    $otherBranch = Branch::factory()->for($otherTenant)->create([
        'code' => 'JKT',
        'slug' => 'jakarta',
    ]);

    expect($otherBranch->tenant->is($otherTenant))->toBeTrue();
});

test('a user can join multiple tenants but cannot duplicate a tenant membership', function () {
    $user = User::factory()->create();
    $firstTenant = Tenant::factory()->create();
    $secondTenant = Tenant::factory()->create();

    $firstMembership = TenantMembership::factory()->for($firstTenant)->for($user)->create();
    $secondMembership = TenantMembership::factory()->for($secondTenant)->for($user)->create();

    expect($user->tenantMemberships)->toHaveCount(2)
        ->and($firstMembership->tenant->is($firstTenant))->toBeTrue()
        ->and($secondMembership->tenant->is($secondTenant))->toBeTrue();

    expect(fn () => TenantMembership::factory()->for($firstTenant)->for($user)->create())
        ->toThrow(QueryException::class);

    expect(TenantMembership::factory()->suspended()->create()->status)->toBe('suspended');
});

test('roles can only link permissions with the same scope', function () {
    $tenant = Tenant::factory()->create();
    $role = TenantRole::factory()->for($tenant)->tenantScoped()->create();
    $tenantPermission = Permission::factory()->create(['code' => 'tenant.view', 'scope' => 'tenant']);
    $branchPermission = Permission::factory()->branchScoped()->create(['code' => 'branch.view']);

    $role->permissions()->attach($tenantPermission->id, [
        'tenant_id' => $tenant->id,
        'role_scope' => 'tenant',
    ]);

    expect($role->permissions()->count())->toBe(1);
    expect(fn () => $role->permissions()->attach($branchPermission->id, [
        'tenant_id' => $tenant->id,
        'role_scope' => 'tenant',
    ]))->toThrow(QueryException::class);
    expect(fn () => $role->permissions()->attach($tenantPermission->id, [
        'tenant_id' => $tenant->id,
        'role_scope' => 'tenant',
    ]))->toThrow(QueryException::class);
});

test('tenant role assignments support multiple tenant roles and reject cross-tenant or branch roles', function () {
    $tenant = Tenant::factory()->create();
    $otherTenant = Tenant::factory()->create();
    $membership = TenantMembership::factory()->for($tenant)->create();
    $role = TenantRole::factory()->for($tenant)->tenantScoped()->create();
    $secondRole = TenantRole::factory()->for($tenant)->tenantScoped()->create();
    $otherRole = TenantRole::factory()->for($otherTenant)->tenantScoped()->create();
    $branchRole = TenantRole::factory()->for($tenant)->branchScoped()->create();

    $assignment = TenantRoleAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'tenant_membership_id' => $membership->id,
        'tenant_role_id' => $role->id,
    ]);
    TenantRoleAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'tenant_membership_id' => $membership->id,
        'tenant_role_id' => $secondRole->id,
    ]);

    expect($membership->tenantRoleAssignments)->toHaveCount(2)
        ->and($assignment->role->is($role))->toBeTrue();

    expect(fn () => TenantRoleAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'tenant_membership_id' => $membership->id,
        'tenant_role_id' => $role->id,
    ]))->toThrow(QueryException::class);
    expect(fn () => TenantRoleAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'tenant_membership_id' => $membership->id,
        'tenant_role_id' => $otherRole->id,
    ]))->toThrow(QueryException::class);
    expect(fn () => TenantRoleAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'tenant_membership_id' => $membership->id,
        'tenant_role_id' => $branchRole->id,
    ]))->toThrow(QueryException::class);
});

test('branch assignments allow different branch roles and reject inconsistent tenants', function () {
    $tenant = Tenant::factory()->create();
    $otherTenant = Tenant::factory()->create();
    $membership = TenantMembership::factory()->for($tenant)->create();
    $otherMembership = TenantMembership::factory()->for($otherTenant)->create();
    $branch = Branch::factory()->for($tenant)->create();
    $otherBranch = Branch::factory()->for($otherTenant)->create();
    $managerRole = TenantRole::factory()->for($tenant)->branchScoped()->create(['slug' => 'manager']);
    $cashierRole = TenantRole::factory()->for($tenant)->branchScoped()->create(['slug' => 'cashier']);
    $otherRole = TenantRole::factory()->for($otherTenant)->branchScoped()->create();

    BranchRoleAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'tenant_membership_id' => $membership->id,
        'branch_id' => $branch->id,
        'tenant_role_id' => $managerRole->id,
    ]);
    $secondBranch = Branch::factory()->for($tenant)->create();
    BranchRoleAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'tenant_membership_id' => $membership->id,
        'branch_id' => $secondBranch->id,
        'tenant_role_id' => $cashierRole->id,
    ]);

    expect($membership->branchRoleAssignments)->toHaveCount(2);

    expect(fn () => BranchRoleAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'tenant_membership_id' => $membership->id,
        'branch_id' => $otherBranch->id,
        'tenant_role_id' => $managerRole->id,
    ]))->toThrow(QueryException::class);
    expect(fn () => BranchRoleAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'tenant_membership_id' => $membership->id,
        'branch_id' => $branch->id,
        'tenant_role_id' => $otherRole->id,
    ]))->toThrow(QueryException::class);
    expect(fn () => BranchRoleAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'tenant_membership_id' => $otherMembership->id,
        'branch_id' => $branch->id,
        'tenant_role_id' => $managerRole->id,
    ]))->toThrow(QueryException::class);
    expect(fn () => BranchRoleAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'tenant_membership_id' => $membership->id,
        'branch_id' => $branch->id,
        'tenant_role_id' => $managerRole->id,
    ]))->toThrow(QueryException::class);
});

test('tenant and branch deletes are restricted while referenced', function () {
    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->for($tenant)->create();
    $membership = TenantMembership::factory()->for($tenant)->create();
    $role = TenantRole::factory()->for($tenant)->branchScoped()->create();

    BranchRoleAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'tenant_membership_id' => $membership->id,
        'branch_id' => $branch->id,
        'tenant_role_id' => $role->id,
    ]);

    expect(fn () => $tenant->delete())->toThrow(QueryException::class);
    expect(fn () => $branch->delete())->toThrow(QueryException::class);
});
