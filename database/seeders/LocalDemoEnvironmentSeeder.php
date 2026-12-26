<?php

namespace Database\Seeders;

use App\Core\Tenancy\TenantContext;
use App\Models\Core\Authorization\Models\BranchRoleAssignment;
use App\Models\Core\Authorization\Models\Permission;
use App\Models\Core\Authorization\Models\TenantRole;
use App\Models\Core\Authorization\Models\TenantRoleAssignment;
use App\Models\Core\Organization\Models\Branch;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Core\Tenancy\Models\TenantMembership;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Models\Modules\Inventory\Models\WarehouseUserAssignment;
use App\Models\Modules\Platform\Models\PlatformAdministrator;
use App\Models\Modules\Platform\Models\PlatformAuditEvent;
use App\Models\Modules\PointOfSales\Models\PosRegister;
use App\Models\User;
use App\Modules\Inventory\Actions\SeedInventoryDemoData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class LocalDemoEnvironmentSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Demo accounts can only be seeded in local or testing environments.');
        }

        $password = config('demo.account_password');

        if (! is_string($password) || mb_strlen($password) < 12) {
            throw new RuntimeException('Set DEMO_ACCOUNT_PASSWORD to a value with at least 12 characters before seeding demo accounts.');
        }

        DB::transaction(function () use ($password): void {
            $administrator = $this->firstOrCreateVerifiedUser(
                (string) config('demo.admin_email'),
                'Demo Platform Administrator',
                $password,
            );
            $manager = $this->firstOrCreateVerifiedUser(
                (string) config('demo.manager_email'),
                'Demo Outlet Manager',
                $password,
            );
            $warehouseStaff = $this->firstOrCreateVerifiedUser(
                (string) config('demo.warehouse_staff_email'),
                'Demo Warehouse Staff',
                $password,
            );
            $cashier = $this->firstOrCreateVerifiedUser(
                (string) config('demo.cashier_email'),
                'Demo Cashier (Inventory Read Only)',
                $password,
            );

            $this->ensureInventoryPermissions();
            $this->grantPlatformAdministrator($administrator);

            $result = app(SeedInventoryDemoData::class)->handle($administrator);
            $tenant = $result['tenant'];
            $branch = $result['branch'];
            $warehouse = $result['warehouse'];
            $this->ensureRoleNavigationPermissions();
            $context = app(TenantContext::class);
            $ownerMembership = TenantMembership::query()->where('tenant_id', $tenant->getKey())
                ->where('user_id', $administrator->getKey())->firstOrFail();
            $context->resolveTenant($tenant, $ownerMembership, $administrator);
            $context->resolveBranch($branch);
            try {
                PosRegister::query()->firstOrCreate([
                    'tenant_id' => $tenant->getKey(),
                    'branch_id' => $branch->getKey(),
                    'code' => 'KASIR-01',
                ], [
                    'warehouse_id' => $warehouse->getKey(),
                    'name' => 'Kasir Utama',
                    'status' => 'active',
                ]);
            } finally {
                $context->clear();
            }
            $this->assignTenantRole($tenant, $branch, $warehouse, $administrator, 'owner', [
                'inventory.read',
                'subscription.billing.manage',
                'pos.read', 'pos.registers.manage', 'pos.shifts.open', 'pos.shifts.close', 'pos.checkout',
                'dashboard.read',
                'pos.discounts.apply', 'pos.returns.manage', 'pos.cash.movements.manage', 'pos.reports.read',
            ]);
            $ownerRole = TenantRole::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('scope', 'tenant')
                ->where('slug', 'demo-owner')
                ->firstOrFail();
            foreach (['inventory.adjustments.submit', 'inventory.adjustments.approve', 'inventory.opnames.submit', 'inventory.opnames.approve', 'inventory.transfers.manage', 'inventory.reports.export', 'inventory.dashboard.multi_outlet'] as $permissionCode) {
                $permission = Permission::query()->where('code', $permissionCode)->firstOrFail();
                $ownerRole->permissions()->syncWithoutDetaching([$permission->getKey() => [
                    'tenant_id' => $tenant->getKey(),
                    'role_scope' => 'tenant',
                ]]);
            }

            $this->assignTenantRole($tenant, $branch, $warehouse, $manager, 'manager', [
                'pos.read', 'pos.registers.manage', 'pos.shifts.open', 'pos.shifts.close', 'pos.checkout',
                'dashboard.read',
                'pos.discounts.apply', 'pos.returns.manage', 'pos.cash.movements.manage', 'pos.reports.read',
                'inventory.read',
                'inventory.products.manage',
                'inventory.warehouses.manage',
                'inventory.stocks.post',
                'inventory.adjustments.submit',
                'inventory.adjustments.approve',
                'inventory.opnames.submit',
                'inventory.opnames.approve',
                'inventory.transfers.manage',
                'inventory.reports.export',
                'inventory.dashboard.multi_outlet',
            ]);
            $this->assignTenantRole($tenant, $branch, $warehouse, $warehouseStaff, 'warehouse-staff', [
                'dashboard.read',
                'inventory.read',
                'inventory.stocks.post',
                'inventory.adjustments.submit',
                'inventory.opnames.submit',
            ]);
            $this->assignTenantRole($tenant, $branch, $warehouse, $cashier, 'cashier-read-only', [
                'dashboard.read',
                'inventory.read',
                'pos.read', 'pos.shifts.open', 'pos.shifts.close', 'pos.checkout',
            ]);
        });
    }

    private function firstOrCreateVerifiedUser(string $email, string $name, string $password): User
    {
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException("Invalid configured demo email address: {$email}");
        }

        $user = User::query()->firstOrCreate(['email' => $email], [
            'name' => $name,
            'password' => $password,
        ]);

        if ($user->wasRecentlyCreated) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        if ($user->email_verified_at === null) {
            throw ValidationException::withMessages([
                'email' => "The existing demo user {$email} is unverified. Verify it manually before seeding roles.",
            ]);
        }

        return $user;
    }

    private function ensureInventoryPermissions(): void
    {
        $permissions = [
            'inventory.read' => 'View inventory',
            'inventory.products.manage' => 'Manage inventory products',
            'inventory.warehouses.manage' => 'Manage inventory warehouses',
            'inventory.stocks.post' => 'Post inventory stock documents',
            'inventory.adjustments.submit' => 'Submit inventory adjustments',
            'inventory.adjustments.approve' => 'Approve inventory adjustments',
            'inventory.opnames.submit' => 'Submit stock opname counts',
            'inventory.opnames.approve' => 'Approve stock opname counts',
            'inventory.transfers.manage' => 'Manage inventory transfers',
            'inventory.reports.export' => 'Export inventory reports',
            'inventory.dashboard.multi_outlet' => 'View inventory across tenant outlets',
        ];

        foreach ($permissions as $code => $name) {
            Permission::query()->firstOrCreate(['code' => $code], [
                'scope' => 'tenant',
                'name' => $name,
                'module' => 'inventory',
            ]);
        }
    }

    private function ensureRoleNavigationPermissions(): void
    {
        foreach ([
            'dashboard.read' => ['View outlet dashboard', 'branch', 'core'],
            'subscription.billing.manage' => ['Manage subscription billing', 'tenant', 'subscription'],
            'pos.read' => 'View POS and sales',
            'pos.registers.manage' => 'Manage POS registers',
            'pos.shifts.open' => 'Open POS shifts',
            'pos.checkout' => 'Complete POS checkout',
            'pos.discounts.apply' => 'Apply sale discounts',
            'pos.returns.manage' => 'Manage POS returns',
            'pos.shifts.close' => 'Close POS shifts',
            'pos.cash.movements.manage' => 'Manage POS cash movements',
            'pos.reports.read' => 'View POS reports',
        ] as $code => $definition) {
            [$name, $scope, $module] = is_array($definition)
                ? $definition
                : [$definition, 'branch', 'point_of_sales'];
            Permission::query()->firstOrCreate(['code' => $code], [
                'scope' => $scope,
                'name' => $name,
                'module' => $module,
            ]);
        }
    }

    /** @param array<int, string> $permissionCodes */
    private function assignTenantRole(
        Tenant $tenant,
        Branch $branch,
        Warehouse $warehouse,
        User $user,
        string $roleSlug,
        array $permissionCodes,
    ): void {
        $membership = TenantMembership::query()->firstOrCreate([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $user->getKey(),
        ], ['status' => 'active']);

        if ($membership->status !== 'active') {
            throw ValidationException::withMessages([
                'membership' => "The demo membership for {$user->email} is not active; it was left unchanged.",
            ]);
        }

        $role = TenantRole::query()->firstOrCreate([
            'tenant_id' => $tenant->getKey(),
            'scope' => 'tenant',
            'slug' => 'demo-'.$roleSlug,
        ], [
            'name' => str($roleSlug)->replace('-', ' ')->title()->toString(),
            'status' => 'active',
            'description' => 'Local demo role.',
            'is_system' => true,
        ]);

        foreach ($permissionCodes as $permissionCode) {
            $permission = Permission::query()->where('code', $permissionCode)->firstOrFail();
            if ($permission->scope === 'tenant') {
                $role->permissions()->syncWithoutDetaching([$permission->getKey() => [
                    'tenant_id' => $tenant->getKey(),
                    'role_scope' => 'tenant',
                ]]);
            }
        }

        TenantRoleAssignment::query()->firstOrCreate([
            'tenant_id' => $tenant->getKey(),
            'tenant_membership_id' => $membership->getKey(),
            'role_scope' => 'tenant',
            'tenant_role_id' => $role->getKey(),
        ]);

        $branchRole = TenantRole::query()->firstOrCreate([
            'tenant_id' => $tenant->getKey(),
            'scope' => 'branch',
            'slug' => 'demo-branch-'.$roleSlug,
        ], [
            'name' => str($roleSlug)->replace('-', ' ')->title()->append(' Branch')->toString(),
            'status' => 'active',
            'description' => 'Local demo branch access.',
            'is_system' => true,
        ]);

        foreach ($permissionCodes as $permissionCode) {
            $permission = Permission::query()->where('code', $permissionCode)->firstOrFail();
            if ($permission->scope === 'branch') {
                $branchRole->permissions()->syncWithoutDetaching([$permission->getKey() => [
                    'tenant_id' => $tenant->getKey(),
                    'role_scope' => 'branch',
                ]]);
            }
        }

        BranchRoleAssignment::query()->firstOrCreate([
            'tenant_id' => $tenant->getKey(),
            'tenant_membership_id' => $membership->getKey(),
            'branch_id' => $branch->getKey(),
            'role_scope' => 'branch',
            'tenant_role_id' => $branchRole->getKey(),
        ]);

        $context = app(TenantContext::class);
        $context->resolveTenant($tenant, $membership, $user);
        $context->resolveBranch($branch);

        try {
            WarehouseUserAssignment::query()->firstOrCreate([
                'tenant_id' => $tenant->getKey(),
                'warehouse_id' => $warehouse->getKey(),
                'tenant_membership_id' => $membership->getKey(),
            ]);
        } finally {
            $context->clear();
        }
    }

    private function grantPlatformAdministrator(User $administrator): void
    {
        $platformAdministrator = PlatformAdministrator::query()->firstOrCreate([
            'user_id' => $administrator->getKey(),
        ]);

        if ($platformAdministrator->wasRecentlyCreated) {
            PlatformAuditEvent::query()->create([
                'actor_user_id' => $administrator->getKey(),
                'event_type' => 'platform.administrator.grant',
                'subject_type' => User::class,
                'subject_id' => $administrator->getKey(),
                'before_values' => ['is_platform_administrator' => false],
                'after_values' => ['is_platform_administrator' => true],
                'reason' => 'Granted by the local demo environment seeder.',
            ]);
        }
    }
}
