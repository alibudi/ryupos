<?php

namespace Database\Seeders;

use App\Core\Tenancy\Actions\OnboardTenantWorkspace;
use App\Core\Tenancy\TenantContext;
use App\Models\Core\Authorization\Models\BranchRoleAssignment;
use App\Models\Core\Authorization\Models\Permission;
use App\Models\Core\Authorization\Models\TenantRole;
use App\Models\Core\Authorization\Models\TenantRoleAssignment;
use App\Models\Core\Organization\Models\Branch;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Core\Tenancy\Models\TenantMembership;
use App\Models\Modules\Inventory\Models\InventoryUnit;
use App\Models\Modules\Inventory\Models\OutletWarehouse;
use App\Models\Modules\Inventory\Models\Product;
use App\Models\Modules\Inventory\Models\ProductCategory;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Models\Modules\Inventory\Models\WarehouseUserAssignment;
use App\Models\Modules\Platform\Models\Plan;
use App\Models\Modules\Platform\Models\PlatformAdministrator;
use App\Models\Modules\Platform\Models\PlatformAuditEvent;
use App\Models\Modules\PointOfSales\Models\PosRegister;
use App\Models\Modules\PointOfSales\Models\PosSale;
use App\Models\Modules\PointOfSales\Models\PosShift;
use App\Models\Modules\Subscription\Models\Subscription;
use App\Models\User;
use App\Modules\Inventory\Actions\PostStockDocument;
use App\Modules\Inventory\Enums\StockDocumentType;
use App\Modules\PointOfSales\Actions\ClosePosShift;
use App\Modules\PointOfSales\Actions\CompleteSale;
use App\Modules\PointOfSales\Actions\OpenRegisterShift;
use App\Modules\Subscription\Actions\StartSubscriptionTrial;
use App\Modules\Subscription\Enums\BillingInterval;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DemoEnvironmentSeeder extends Seeder
{
    private const string DEMO_PASSWORD = 'DemoRyuPOS@2026';

    private const string TENANT_SLUG = 'demo-store';

    private const string TENANT_NAME = 'Demo Store Indonesia';

    private const string BRANCH_NAME = 'Demo Store - Pusat';

    private const string BRANCH_CODE = 'DEMO-001';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing', 'development'])) {
            throw new RuntimeException('DemoEnvironmentSeeder can only run in local, development, or testing environments.');
        }

        $platformAdmin = $this->firstOrCreateDemoUser('platform.admin@ryupos.test', 'Demo Platform Admin');
        $owner = $this->firstOrCreateDemoUser('owner@demo-store.test', 'Demo Owner');
        $admin = $this->firstOrCreateDemoUser('admin@demo-store.test', 'Demo Admin');
        $manager = $this->firstOrCreateDemoUser('manager@demo-store.test', 'Demo Manager');
        $cashier = $this->firstOrCreateDemoUser('cashier@demo-store.test', 'Demo Cashier');
        $inventoryStaff = $this->firstOrCreateDemoUser('inventory@demo-store.test', 'Demo Inventory');

        $this->grantPlatformAdministrator($platformAdmin);

        $tenant = Tenant::query()->where('slug', self::TENANT_SLUG)->first();
        if ($tenant === null) {
            $onboarded = app(OnboardTenantWorkspace::class)->handle(
                actor: $owner,
                name: self::TENANT_NAME,
                slug: self::TENANT_SLUG,
                branchName: self::BRANCH_NAME,
                branchCode: self::BRANCH_CODE,
                idempotencyKey: 'demo-store-onboard-v1',
            );
            $tenant = $onboarded['tenant'];
            $branch = $onboarded['branch'];
            $ownerMembership = $onboarded['membership'];
        } else {
            $branch = Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('code', self::BRANCH_CODE)
                ->firstOrFail();
            $ownerMembership = TenantMembership::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $owner->getKey())
                ->firstOrFail();
        }

        $this->ensureActiveTrialSubscription($tenant, $owner);
        $tenant = $tenant->fresh();

        $context = app(TenantContext::class);
        $context->resolveTenant($tenant, $ownerMembership, $owner);
        $context->resolveBranch($branch);
        Auth::login($owner);

        try {
            $unit = InventoryUnit::query()->firstOrCreate([
                'tenant_id' => $tenant->getKey(),
                'code' => 'PCS',
            ], ['name' => 'Pcs', 'decimal_places' => 0, 'status' => 'active']);

            $warehouse = Warehouse::query()->firstOrCreate([
                'tenant_id' => $tenant->getKey(),
                'code' => 'DEMO-WH-01',
            ], ['name' => 'Gudang Pusat Demo Store', 'status' => 'active']);

            OutletWarehouse::query()->firstOrCreate([
                'tenant_id' => $tenant->getKey(),
                'branch_id' => $branch->getKey(),
                'warehouse_id' => $warehouse->getKey(),
            ], ['is_default' => true]);

            $this->assignWarehouse($tenant, $warehouse, $ownerMembership);

            $adminMembership = $this->assignMemberRole(
                tenant: $tenant,
                branch: $branch,
                warehouse: $warehouse,
                user: $admin,
                tenantRoleSlug: 'demo-tenant-admin',
                tenantRoleName: 'Tenant Admin',
                tenantPermissions: [
                    'subscription.billing.manage',
                    'inventory.read',
                    'inventory.products.manage',
                    'inventory.warehouses.manage',
                    'inventory.dashboard.multi_outlet',
                ],
                branchRoleSlug: 'demo-branch-admin',
                branchRoleName: 'Admin Cabang',
                branchPermissions: ['dashboard.read'],
            );

            $managerMembership = $this->assignMemberRole(
                tenant: $tenant,
                branch: $branch,
                warehouse: $warehouse,
                user: $manager,
                tenantRoleSlug: 'demo-manager',
                tenantRoleName: 'Manager',
                tenantPermissions: [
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
                ],
                branchRoleSlug: 'demo-branch-manager',
                branchRoleName: 'Manager Cabang',
                branchPermissions: [
                    'dashboard.read',
                    'pos.read',
                    'pos.registers.manage',
                    'pos.shifts.open',
                    'pos.shifts.close',
                    'pos.checkout',
                    'pos.discounts.apply',
                    'pos.returns.manage',
                    'pos.cash.movements.manage',
                    'pos.reports.read',
                ],
            );

            $cashierMembership = $this->assignMemberRole(
                tenant: $tenant,
                branch: $branch,
                warehouse: $warehouse,
                user: $cashier,
                tenantRoleSlug: null,
                tenantRoleName: null,
                tenantPermissions: [],
                branchRoleSlug: 'demo-branch-cashier',
                branchRoleName: 'Cashier',
                branchPermissions: [
                    'dashboard.read',
                    'pos.read',
                    'pos.shifts.open',
                    'pos.shifts.close',
                    'pos.checkout',
                ],
            );

            $inventoryMembership = $this->assignMemberRole(
                tenant: $tenant,
                branch: $branch,
                warehouse: $warehouse,
                user: $inventoryStaff,
                tenantRoleSlug: 'demo-inventory-staff',
                tenantRoleName: 'Inventory Staff',
                tenantPermissions: [
                    'inventory.read',
                    'inventory.products.manage',
                    'inventory.stocks.post',
                    'inventory.adjustments.submit',
                    'inventory.opnames.submit',
                ],
                branchRoleSlug: 'demo-branch-inventory-staff',
                branchRoleName: 'Inventory Staff Cabang',
                branchPermissions: ['dashboard.read'],
            );

            $this->assertNotNullMember($adminMembership, $managerMembership, $cashierMembership, $inventoryMembership);

            // Re-resolve owner context after assigning member roles
            $context->resolveTenant($tenant, $ownerMembership, $owner);
            $context->resolveBranch($branch);
            Auth::login($owner);

            $categories = $this->seedCategories($tenant);
            $products = $this->seedProducts($tenant, $categories, $unit);
            $this->seedInventoryAndSuppliers($tenant, $owner, $warehouse, $products);

            $register = PosRegister::query()->firstOrCreate([
                'tenant_id' => $tenant->getKey(),
                'branch_id' => $branch->getKey(),
                'code' => 'POS-01',
            ], [
                'warehouse_id' => $warehouse->getKey(),
                'name' => 'Kasir Pusat 01',
                'status' => 'active',
            ]);

            $this->seedHistoricalDemoSales($tenant, $branch, $cashier, $cashierMembership, $register, $products);
        } finally {
            $context->clear();
            Auth::logout();
        }
    }

    private function firstOrCreateDemoUser(string $email, string $name): User
    {
        $user = User::query()->where('email', $email)->first();

        if ($user !== null) {
            return $user;
        }

        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => self::DEMO_PASSWORD,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    private function grantPlatformAdministrator(User $user): void
    {
        $admin = PlatformAdministrator::query()->firstOrCreate([
            'user_id' => $user->getKey(),
        ]);

        if ($admin->wasRecentlyCreated) {
            PlatformAuditEvent::query()->create([
                'actor_user_id' => $user->getKey(),
                'event_type' => 'platform.administrator.grant',
                'subject_type' => User::class,
                'subject_id' => $user->getKey(),
                'before_values' => ['is_platform_administrator' => false],
                'after_values' => ['is_platform_administrator' => true],
                'reason' => 'Granted by DemoEnvironmentSeeder for local development only.',
            ]);
        }
    }

    private function ensureActiveTrialSubscription(Tenant $tenant, User $owner): void
    {
        $existing = Subscription::query()->where('tenant_id', $tenant->getKey())->exists();
        if ($existing) {
            return;
        }

        $plan = Plan::query()->firstOrCreate(
            ['slug' => 'demo-store-trial'],
            ['name' => 'Demo Store Trial', 'status' => 'active'],
        );

        $planVersion = $plan->versions()->firstOrCreate(['version' => 1], [
            'status' => 'published',
            'display_name' => 'Demo Store Trial (Local)',
            'description' => 'Paket trial untuk pengujian environment demo lokal.',
            'monthly_price_idr' => 299000,
            'yearly_price_idr' => 2990000,
            'module_codes' => ['inventory', 'point_of_sales'],
            'entitlements' => [
                'inventory.basic' => true,
                'inventory.transfers' => true,
                'inventory.multi_outlet_dashboard' => true,
                'point_of_sales.checkout' => true,
            ],
            'limits' => [
                'inventory.outlets_limit' => 3,
                'inventory.warehouses_limit' => 3,
            ],
            'trial_days' => 30,
            'sort_order' => 999,
            'is_featured' => false,
            'cta_label' => 'Demo Trial',
            'published_at' => now(),
            'sellable_at' => now(),
        ]);

        app(StartSubscriptionTrial::class)->handle(
            tenant: $tenant,
            actor: $owner,
            selectedPlanVersion: $planVersion,
            billingInterval: BillingInterval::Monthly,
        );
    }

    private function assignWarehouse(Tenant $tenant, Warehouse $warehouse, TenantMembership $membership): void
    {
        WarehouseUserAssignment::query()->firstOrCreate([
            'tenant_id' => $tenant->getKey(),
            'warehouse_id' => $warehouse->getKey(),
            'tenant_membership_id' => $membership->getKey(),
        ]);
    }

    /**
     * @param  array<int, string>  $tenantPermissions
     * @param  array<int, string>  $branchPermissions
     */
    private function assignMemberRole(
        Tenant $tenant,
        Branch $branch,
        Warehouse $warehouse,
        User $user,
        ?string $tenantRoleSlug,
        ?string $tenantRoleName,
        array $tenantPermissions,
        string $branchRoleSlug,
        string $branchRoleName,
        array $branchPermissions,
    ): TenantMembership {
        $membership = TenantMembership::query()->firstOrCreate([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $user->getKey(),
        ], ['status' => 'active']);

        if ($membership->status !== 'active') {
            throw ValidationException::withMessages([
                'membership' => "Demo membership for {$user->email} is not active; left unchanged.",
            ]);
        }

        if ($tenantRoleSlug !== null && $tenantRoleName !== null) {
            $tenantRole = TenantRole::query()->firstOrCreate([
                'tenant_id' => $tenant->getKey(),
                'scope' => 'tenant',
                'slug' => $tenantRoleSlug,
            ], [
                'name' => $tenantRoleName,
                'status' => 'active',
                'description' => 'Demo environment tenant role.',
                'is_system' => false,
            ]);

            foreach ($tenantPermissions as $code) {
                $permission = Permission::query()->where('code', $code)->where('scope', 'tenant')->firstOrFail();
                $tenantRole->permissions()->syncWithoutDetaching([$permission->getKey() => [
                    'tenant_id' => $tenant->getKey(),
                    'role_scope' => 'tenant',
                ]]);
            }

            TenantRoleAssignment::query()->firstOrCreate([
                'tenant_id' => $tenant->getKey(),
                'tenant_membership_id' => $membership->getKey(),
                'role_scope' => 'tenant',
                'tenant_role_id' => $tenantRole->getKey(),
            ]);
        }

        $branchRole = TenantRole::query()->firstOrCreate([
            'tenant_id' => $tenant->getKey(),
            'scope' => 'branch',
            'slug' => $branchRoleSlug,
        ], [
            'name' => $branchRoleName,
            'status' => 'active',
            'description' => 'Demo environment branch role.',
            'is_system' => false,
        ]);

        foreach ($branchPermissions as $code) {
            $permission = Permission::query()->where('code', $code)->where('scope', 'branch')->firstOrFail();
            $branchRole->permissions()->syncWithoutDetaching([$permission->getKey() => [
                'tenant_id' => $tenant->getKey(),
                'role_scope' => 'branch',
            ]]);
        }

        BranchRoleAssignment::query()->firstOrCreate([
            'tenant_id' => $tenant->getKey(),
            'tenant_membership_id' => $membership->getKey(),
            'branch_id' => $branch->getKey(),
            'role_scope' => 'branch',
            'tenant_role_id' => $branchRole->getKey(),
        ]);

        $this->assignWarehouse($tenant, $warehouse, $membership);

        return $membership;
    }

    private function assertNotNullMember(TenantMembership ...$memberships): void
    {
        if (count($memberships) < 4) {
            throw new RuntimeException('Expected four demo member roles.');
        }
    }

    /** @return array<string, ProductCategory> */
    private function seedCategories(Tenant $tenant): array
    {
        $definitions = [
            'minuman' => 'Minuman',
            'makanan' => 'Makanan',
            'snack' => 'Snack',
            'kebutuhan-harian' => 'Kebutuhan Harian',
            'perlengkapan' => 'Perlengkapan',
        ];

        $categories = [];
        foreach ($definitions as $slug => $name) {
            $categories[$slug] = ProductCategory::query()->firstOrCreate([
                'tenant_id' => $tenant->getKey(),
                'slug' => $slug,
            ], ['name' => $name, 'status' => 'active']);
        }

        return $categories;
    }

    /**
     * @param  array<string, ProductCategory>  $categories
     * @return array<string, Product>
     */
    private function seedProducts(Tenant $tenant, array $categories, InventoryUnit $unit): array
    {
        $catalog = [
            ['DS-001', '8991000000001', 'minuman', 'Air Mineral 600ml', 2500, 5000, 0],
            ['DS-002', '8991000000002', 'minuman', 'Teh Melati Botol 450ml', 4500, 8000, 0],
            ['DS-003', '8991000000003', 'minuman', 'Kopi Susu Dingin 250ml', 9000, 15000, 1100],
            ['DS-004', '8991000000004', 'minuman', 'Jus Jeruk Kemasan 300ml', 7000, 12000, 0],
            ['DS-005', '8991000000005', 'makanan', 'Mi Instan Goreng', 2500, 4000, 0],
            ['DS-006', '8991000000006', 'makanan', 'Roti Tawar Gandum', 11000, 18000, 0],
            ['DS-007', '8991000000007', 'makanan', 'Nasi Bento Ayam Teriyaki', 18000, 28000, 1100],
            ['DS-008', '8991000000008', 'makanan', 'Sandwich Telur Keju', 12000, 20000, 1100],
            ['DS-009', '8991000000009', 'snack', 'Keripik Kentang Original', 8000, 13000, 0],
            ['DS-010', '8991000000010', 'snack', 'Biskuit Cokelat Klasik', 6500, 11000, 0],
            ['DS-011', '8991000000011', 'snack', 'Kacang Panggang Asin', 5500, 9500, 0],
            ['DS-012', '8991000000012', 'snack', 'Cokelat Batang Susu', 10000, 16500, 1100],
            ['DS-013', '8991000000013', 'kebutuhan-harian', 'Sabun Mandi Cair 250ml', 14000, 22000, 1100],
            ['DS-014', '8991000000014', 'kebutuhan-harian', 'Pasta Gigi Herbal 120g', 9500, 15000, 1100],
            ['DS-015', '8991000000015', 'kebutuhan-harian', 'Tisu Wajah 250 Sheet', 11500, 18500, 0],
            ['DS-016', '8991000000016', 'kebutuhan-harian', 'Deterjen Cair 500ml', 13000, 21000, 1100],
            ['DS-017', '8991000000017', 'perlengkapan', 'Pulpen Gel Hitam', 3500, 6500, 0],
            ['DS-018', '8991000000018', 'perlengkapan', 'Buku Catatan A5', 10000, 17000, 0],
            ['DS-019', '8991000000019', 'perlengkapan', 'Kantong Belanja Lipat', 8500, 15000, 0],
            ['DS-020', '8991000000020', 'perlengkapan', 'Baterai AA Isi 4', 15000, 25000, 1100],
        ];

        $products = [];
        foreach ($catalog as [$sku, $barcode, $categorySlug, $name, $purchasePrice, $sellingPrice, $taxBps]) {
            $products[$sku] = Product::query()->firstOrCreate([
                'tenant_id' => $tenant->getKey(),
                'sku' => $sku,
            ], [
                'product_category_id' => $categories[$categorySlug]->getKey(),
                'inventory_unit_id' => $unit->getKey(),
                'name' => $name,
                'barcode' => $barcode,
                'purchase_price_idr' => $purchasePrice,
                'selling_price_idr' => $sellingPrice,
                'tax_rate_basis_points' => $taxBps,
                'status' => 'active',
            ]);
        }

        return $products;
    }

    /** @param array<string, Product> $products */
    private function seedInventoryAndSuppliers(Tenant $tenant, User $owner, Warehouse $warehouse, array $products): void
    {
        $postStock = app(PostStockDocument::class);

        $openingItems = array_values(array_map(static fn (Product $product): array => [
            'product_id' => $product->getKey(),
            'quantity' => '40',
        ], $products));

        $postStock->handle(
            tenant: $tenant,
            actor: $owner,
            warehouse: $warehouse,
            type: StockDocumentType::Opening,
            items: $openingItems,
            idempotencyKey: 'demo-store-opening-v1',
            reference: 'DEMO-OPENING-001',
            reason: 'Saldo awal demo Demo Store Indonesia',
        );

        $supplierReceipts = [
            ['demo-store-rcpt-01', 'DEMO-SUP-001', 'PT Sumber Minuman Nusantara', ['DS-001', 'DS-002', 'DS-003', 'DS-004']],
            ['demo-store-rcpt-02', 'DEMO-SUP-002', 'CV Pangan Sejahtera', ['DS-005', 'DS-006', 'DS-007', 'DS-008']],
            ['demo-store-rcpt-03', 'DEMO-SUP-003', 'PT Cemilan Jaya Abadi', ['DS-009', 'DS-010', 'DS-011', 'DS-012']],
            ['demo-store-rcpt-04', 'DEMO-SUP-004', 'CV Kebutuhan Kita', ['DS-013', 'DS-014', 'DS-015', 'DS-016']],
            ['demo-store-rcpt-05', 'DEMO-SUP-005', 'PT Perlengkapan Ritel Mandiri', ['DS-017', 'DS-018', 'DS-019', 'DS-020']],
        ];

        foreach ($supplierReceipts as [$key, $ref, $supplierName, $skus]) {
            $items = array_map(static fn (string $sku): array => [
                'product_id' => $products[$sku]->getKey(),
                'quantity' => '15',
            ], $skus);

            $postStock->handle(
                tenant: $tenant,
                actor: $owner,
                warehouse: $warehouse,
                type: StockDocumentType::Receipt,
                items: $items,
                idempotencyKey: $key,
                reference: $ref,
                reason: 'Penerimaan barang demo (supplier fiktif)',
                sourceName: $supplierName,
            );
        }
    }

    /** @param array<string, Product> $products */
    private function seedHistoricalDemoSales(
        Tenant $tenant,
        Branch $branch,
        User $cashier,
        TenantMembership $cashierMembership,
        PosRegister $register,
        array $products,
    ): void {
        if (PosSale::query()->where('tenant_id', $tenant->getKey())->where('idempotency_key', 'demo-store-sale-001')->exists()) {
            return;
        }

        $context = app(TenantContext::class);
        $context->resolveTenant($tenant, $cashierMembership, $cashier);
        $context->resolveBranch($branch);
        Auth::login($cashier);

        $shift = app(OpenRegisterShift::class)->handle(
            tenant: $tenant,
            cashier: $cashier,
            registerId: (int) $register->getKey(),
            openingCashIdr: 200000,
        );

        $sales = [
            [
                'idempotency_key' => 'demo-store-sale-001',
                'items' => [
                    ['product_id' => $products['DS-001']->getKey(), 'quantity' => '2'],
                    ['product_id' => $products['DS-009']->getKey(), 'quantity' => '1'],
                ],
                'payment_method' => 'cash',
                'cash_received_idr' => 50000,
                'sold_at' => now()->subDays(3)->setTime(10, 15),
            ],
            [
                'idempotency_key' => 'demo-store-sale-002',
                'items' => [
                    ['product_id' => $products['DS-003']->getKey(), 'quantity' => '2'],
                    ['product_id' => $products['DS-007']->getKey(), 'quantity' => '1'],
                ],
                'payment_method' => 'qris',
                'payment_reference' => 'DEMO-ONLY-QRIS-002',
                'sold_at' => now()->subDays(2)->setTime(14, 30),
            ],
            [
                'idempotency_key' => 'demo-store-sale-003',
                'items' => [
                    ['product_id' => $products['DS-013']->getKey(), 'quantity' => '1'],
                    ['product_id' => $products['DS-018']->getKey(), 'quantity' => '2'],
                ],
                'payment_method' => 'cash',
                'cash_received_idr' => 100000,
                'sold_at' => now()->subDay()->setTime(16, 45),
            ],
        ];

        $completeSale = app(CompleteSale::class);
        foreach ($sales as $saleData) {
            $soldAt = $saleData['sold_at'];
            unset($saleData['sold_at']);
            $saleData['shift_id'] = (int) $shift->getKey();

            $sale = $completeSale->handle($tenant, $cashier, $saleData);
            DB::table('pos_sales')->where('id', $sale->getKey())->update(['sold_at' => $soldAt]);
        }

        $shift = PosShift::query()->findOrFail($shift->getKey());
        app(ClosePosShift::class)->handle(
            tenant: $tenant,
            actor: $cashier,
            shiftId: (int) $shift->getKey(),
            countedCashIdr: (int) $shift->expected_closing_cash_idr,
        );
    }
}
