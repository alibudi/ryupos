<?php

use App\Core\Tenancy\TenantContext;
use App\Models\Core\Authorization\Models\BranchRoleAssignment;
use App\Models\Core\Authorization\Models\TenantRole;
use App\Models\Core\Organization\Models\Branch;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Core\Tenancy\Models\TenantMembership;
use App\Models\Modules\Inventory\Models\InventoryBalance;
use App\Models\Modules\Inventory\Models\InventoryUnit;
use App\Models\Modules\Inventory\Models\OutletWarehouse;
use App\Models\Modules\Inventory\Models\Product;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Models\Modules\Inventory\Models\WarehouseUserAssignment;
use App\Models\User;
use App\Modules\Inventory\Actions\PostStockDocument;
use App\Modules\Inventory\Enums\StockDocumentType;

/** @return array{tenant: Tenant, user: User, warehouse: Warehouse, product: Product} */
function createReconciliationContext(): array
{
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create();
    $membership = TenantMembership::factory()->for($tenant)->for($user)->create();
    $branch = Branch::factory()->for($tenant)->create();
    $role = TenantRole::factory()->for($tenant)->branchScoped()->create();
    BranchRoleAssignment::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'tenant_membership_id' => $membership->getKey(),
        'branch_id' => $branch->getKey(),
        'tenant_role_id' => $role->getKey(),
    ]);

    app(TenantContext::class)->resolveTenant($tenant, $membership, $user);
    app(TenantContext::class)->resolveBranch($branch);

    $warehouse = Warehouse::factory()->for($tenant)->create();
    OutletWarehouse::factory()->for($tenant)->create([
        'branch_id' => $branch->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'is_default' => true,
    ]);
    WarehouseUserAssignment::query()->create([
        'tenant_id' => $tenant->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'tenant_membership_id' => $membership->getKey(),
    ]);
    $unit = InventoryUnit::factory()->for($tenant)->create(['decimal_places' => 3]);
    $product = Product::factory()->for($tenant)->create(['inventory_unit_id' => $unit->getKey()]);

    return compact('tenant', 'user', 'warehouse', 'product');
}

test('inventory reconciliation reports a ledger that matches the stored balance', function () {
    $context = createReconciliationContext();
    app(PostStockDocument::class)->handle(
        $context['tenant'],
        $context['user'],
        $context['warehouse'],
        StockDocumentType::Opening,
        [['product_id' => $context['product']->getKey(), 'quantity' => '8.250']],
        'reconcile-opening-match',
    );

    $this->artisan('inventory:reconcile-balances')
        ->expectsOutputToContain('Inventory balances match the movement ledger.')
        ->assertExitCode(0);
});

test('inventory reconciliation detects a diverged balance and returns failure', function () {
    $context = createReconciliationContext();
    app(PostStockDocument::class)->handle(
        $context['tenant'],
        $context['user'],
        $context['warehouse'],
        StockDocumentType::Opening,
        [['product_id' => $context['product']->getKey(), 'quantity' => '8.250']],
        'reconcile-opening-drift',
    );
    InventoryBalance::query()->where('tenant_id', $context['tenant']->getKey())->update(['quantity_on_hand' => '8.000']);

    $this->artisan('inventory:reconcile-balances', ['--tenant' => $context['tenant']->getKey()])
        ->expectsOutputToContain('Inventory balance reconciliation found 1 mismatch(es).')
        ->assertExitCode(1);
});

test('inventory reconciliation rejects invalid scope and display limit options', function () {
    $this->artisan('inventory:reconcile-balances', ['--tenant' => '0'])->assertExitCode(2);
    $this->artisan('inventory:reconcile-balances', ['--limit' => '1001'])->assertExitCode(2);
});
