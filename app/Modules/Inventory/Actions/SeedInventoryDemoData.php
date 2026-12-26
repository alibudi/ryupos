<?php

namespace App\Modules\Inventory\Actions;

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
use App\Models\Modules\Subscription\Models\Subscription;
use App\Models\User;
use App\Modules\Inventory\Enums\StockDocumentType;
use App\Modules\Subscription\Enums\BillingInterval;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SeedInventoryDemoData
{
    /** @return array{tenant: Tenant, branch: Branch, warehouse: Warehouse, products: int} */
    public function handle(User $owner): array
    {
        if ($owner->email_verified_at === null) {
            throw ValidationException::withMessages(['email' => 'The demo owner email must be verified first.']);
        }

        return DB::transaction(function () use ($owner): array {
            $tenant = Tenant::query()->firstOrCreate(
                ['slug' => 'gotaro-demo'],
                ['name' => 'Gotaro Demo Retail', 'status' => 'active'],
            );

            if ($tenant->status !== 'active') {
                throw ValidationException::withMessages(['tenant' => 'The existing demo tenant is not active.']);
            }

            $membership = TenantMembership::query()->firstOrCreate([
                'tenant_id' => $tenant->getKey(),
                'user_id' => $owner->getKey(),
            ], ['status' => 'active']);

            if ($membership->status !== 'active') {
                throw ValidationException::withMessages(['membership' => 'The existing demo membership is not active.']);
            }

            $tenantRole = TenantRole::query()->firstOrCreate([
                'tenant_id' => $tenant->getKey(),
                'scope' => 'tenant',
                'slug' => 'demo-owner',
            ], ['name' => 'Demo Owner', 'status' => 'active', 'description' => 'Local demo tenant owner.', 'is_system' => true]);
            $branchRole = TenantRole::query()->firstOrCreate([
                'tenant_id' => $tenant->getKey(),
                'scope' => 'branch',
                'slug' => 'demo-branch-owner',
            ], ['name' => 'Demo Branch Owner', 'status' => 'active', 'description' => 'Local demo branch access.', 'is_system' => true]);

            foreach (['inventory.read', 'inventory.products.manage', 'inventory.warehouses.manage', 'inventory.stocks.post'] as $permissionCode) {
                $permission = Permission::query()->where('code', $permissionCode)->where('scope', 'tenant')->firstOrFail();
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

            $branch = Branch::query()->firstOrCreate([
                'tenant_id' => $tenant->getKey(),
                'slug' => 'demo-outlet',
            ], ['name' => 'Demo Outlet', 'code' => 'DEMO-OUTLET', 'status' => 'active']);
            BranchRoleAssignment::query()->firstOrCreate([
                'tenant_id' => $tenant->getKey(),
                'tenant_membership_id' => $membership->getKey(),
                'branch_id' => $branch->getKey(),
                'role_scope' => 'branch',
                'tenant_role_id' => $branchRole->getKey(),
            ]);

            $plan = Plan::query()->firstOrCreate(
                ['slug' => 'gotaro-demo-internal'],
                ['name' => 'Gotaro Demo Internal', 'status' => 'active'],
            );
            $planVersion = $plan->versions()->firstOrCreate(['version' => 1], [
                'status' => 'published',
                'display_name' => 'Gotaro Demo Internal',
                'description' => 'Local-only demo entitlement snapshot.',
                'monthly_price_idr' => 0,
                'yearly_price_idr' => 0,
                'module_codes' => ['inventory', 'point_of_sales'],
                'entitlements' => ['inventory.basic' => true, 'inventory.transfers' => true, 'inventory.multi_outlet_dashboard' => true, 'point_of_sales.checkout' => true],
                'limits' => ['inventory.warehouses_limit' => 1],
                'trial_days' => 0,
                'sort_order' => 999,
                'is_featured' => false,
                'cta_label' => 'Demo only',
            ]);

            $subscription = Subscription::query()->where('tenant_id', $tenant->getKey())->latest('id')->first();
            if ($subscription === null) {
                Subscription::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'plan_version_id' => $planVersion->getKey(),
                    'created_by_user_id' => $owner->getKey(),
                    'status' => 'active',
                    'billing_interval' => BillingInterval::Monthly,
                    'amount_idr' => 0,
                    'currency' => 'IDR',
                    'plan_snapshot' => [
                        'plan_version_id' => $planVersion->getKey(),
                        'module_codes' => ['inventory', 'point_of_sales'],
                        'entitlements' => ['inventory.basic' => true, 'inventory.transfers' => true, 'inventory.multi_outlet_dashboard' => true, 'point_of_sales.checkout' => true],
                        'limits' => ['inventory.warehouses_limit' => 1],
                    ],
                    'current_period_started_at' => now(),
                    'current_period_ends_at' => now()->addYears(10),
                ]);
            } elseif ($subscription->status->value !== 'active' || ! ($subscription->plan_snapshot['entitlements']['inventory.basic'] ?? false)) {
                throw ValidationException::withMessages(['subscription' => 'The existing demo tenant has a non-demo subscription; it was left unchanged.']);
            } elseif ((int) $subscription->plan_version_id === (int) $planVersion->getKey()
                && ! ($subscription->plan_snapshot['entitlements']['point_of_sales.checkout'] ?? false)
            ) {
                $snapshot = $subscription->plan_snapshot;
                $snapshot['module_codes'] = array_values(array_unique([...($snapshot['module_codes'] ?? []), 'inventory', 'point_of_sales']));
                $snapshot['entitlements'] = array_merge($snapshot['entitlements'] ?? [], [
                    'inventory.basic' => true,
                    'inventory.transfers' => true,
                    'inventory.multi_outlet_dashboard' => true,
                    'point_of_sales.checkout' => true,
                ]);
                $subscription->forceFill(['plan_snapshot' => $snapshot])->save();
            }

            $context = app(TenantContext::class);
            $context->resolveTenant($tenant, $membership, $owner);
            $context->resolveBranch($branch);

            try {
                $unit = InventoryUnit::query()->firstOrCreate([
                    'tenant_id' => $tenant->getKey(),
                    'code' => 'PCS',
                ], ['name' => 'Piece', 'decimal_places' => 0, 'status' => 'active']);
                $category = ProductCategory::query()->firstOrCreate([
                    'tenant_id' => $tenant->getKey(),
                    'slug' => 'minuman',
                ], ['name' => 'Minuman', 'status' => 'active']);
                $warehouse = Warehouse::query()->firstOrCreate([
                    'tenant_id' => $tenant->getKey(),
                    'code' => 'DEMO-MAIN',
                ], ['name' => 'Gudang Utama', 'status' => 'active']);
                OutletWarehouse::query()->firstOrCreate([
                    'tenant_id' => $tenant->getKey(),
                    'branch_id' => $branch->getKey(),
                    'warehouse_id' => $warehouse->getKey(),
                ], ['is_default' => true]);
                WarehouseUserAssignment::query()->firstOrCreate([
                    'tenant_id' => $tenant->getKey(),
                    'warehouse_id' => $warehouse->getKey(),
                    'tenant_membership_id' => $membership->getKey(),
                ]);

                $productData = [
                    ['DEMO-TEA', 'Teh Botol', 6000, 9000],
                    ['DEMO-COFFEE', 'Kopi Susu', 10000, 15000],
                    ['DEMO-WATER', 'Air Mineral', 3000, 5000],
                    ['DEMO-CHIPS', 'Keripik Kentang', 8000, 12000],
                    ['DEMO-BISCUIT', 'Biskuit Cokelat', 7000, 11000],
                    ['DEMO-JUICE', 'Jus Jeruk', 9000, 14000],
                    ['DEMO-NOODLE', 'Mi Instan', 2500, 4000],
                    ['DEMO-MILK', 'Susu UHT', 7500, 11000],
                ];
                $products = [];
                foreach ($productData as [$sku, $name, $purchasePrice, $sellingPrice]) {
                    $products[] = Product::query()->firstOrCreate([
                        'tenant_id' => $tenant->getKey(),
                        'sku' => $sku,
                    ], [
                        'product_category_id' => $category->getKey(),
                        'inventory_unit_id' => $unit->getKey(),
                        'name' => $name,
                        'barcode' => null,
                        'purchase_price_idr' => $purchasePrice,
                        'selling_price_idr' => $sellingPrice,
                        'status' => 'active',
                    ]);
                }

                $openingItems = array_map(static fn (Product $product): array => [
                    'product_id' => $product->getKey(),
                    'quantity' => '20',
                ], $products);
                $postDocument = app(PostStockDocument::class);
                $postDocument->handle($tenant, $owner, $warehouse, StockDocumentType::Opening, $openingItems, 'demo-opening-v1', 'DEMO-OPENING', 'Saldo awal data demo');
                $postDocument->handle($tenant, $owner, $warehouse, StockDocumentType::Receipt, [
                    ['product_id' => $products[0]->getKey(), 'quantity' => '12'],
                    ['product_id' => $products[1]->getKey(), 'quantity' => '8'],
                ], 'demo-receipt-v1', 'DEMO-RECEIPT-001', 'Penerimaan contoh', 'Supplier Demo');
                $postDocument->handle($tenant, $owner, $warehouse, StockDocumentType::Issue, [
                    ['product_id' => $products[0]->getKey(), 'quantity' => '3'],
                ], 'demo-issue-v1', 'DEMO-ISSUE-001', 'Pengeluaran contoh');

                return ['tenant' => $tenant, 'branch' => $branch, 'warehouse' => $warehouse, 'products' => count($products)];
            } finally {
                $context->clear();
            }
        }, 3);
    }
}
