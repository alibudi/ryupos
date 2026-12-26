<?php

use App\Core\Tenancy\TenantContext;
use App\Models\Core\Authorization\Models\BranchRoleAssignment;
use App\Models\Core\Authorization\Models\Permission;
use App\Models\Core\Authorization\Models\TenantRole;
use App\Models\Core\Authorization\Models\TenantRoleAssignment;
use App\Models\Core\Organization\Models\Branch;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Core\Tenancy\Models\TenantMembership;
use App\Models\Modules\Inventory\Models\InventoryBalance;
use App\Models\Modules\Inventory\Models\InventoryMovement;
use App\Models\Modules\Inventory\Models\InventoryUnit;
use App\Models\Modules\Inventory\Models\InventoryWorkflowEvent;
use App\Models\Modules\Inventory\Models\OutletWarehouse;
use App\Models\Modules\Inventory\Models\Product;
use App\Models\Modules\Inventory\Models\ProductCategory;
use App\Models\Modules\Inventory\Models\StockDocument;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Models\Modules\Inventory\Models\WarehouseUserAssignment;
use App\Models\Modules\Platform\Models\Plan;
use App\Models\Modules\Subscription\Models\Subscription;
use App\Models\User;
use App\Modules\Inventory\Actions\PostStockDocument;
use App\Modules\Inventory\Actions\SeedInventoryDemoData;
use App\Modules\Inventory\Enums\StockDocumentType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

function createInventoryBranchContext(): array
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $tenant = Tenant::factory()->create();
    $membership = TenantMembership::factory()->for($tenant)->for($user)->create();
    $branch = Branch::factory()->for($tenant)->create();
    $role = TenantRole::factory()->for($tenant)->branchScoped()->create();
    $tenantRole = TenantRole::factory()->for($tenant)->tenantScoped()->create();
    foreach ([
        'inventory.read', 'inventory.stocks.post', 'inventory.products.manage', 'inventory.warehouses.manage',
        'inventory.adjustments.submit', 'inventory.adjustments.approve', 'inventory.opnames.submit',
        'inventory.opnames.approve', 'inventory.transfers.manage', 'inventory.reports.export', 'inventory.dashboard.multi_outlet',
    ] as $code) {
        $permission = Permission::query()->firstOrCreate(
            ['code' => $code],
            ['scope' => 'tenant', 'name' => $code, 'module' => 'inventory'],
        );
        $tenantRole->permissions()->attach($permission->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role_scope' => 'tenant',
        ]);
    }
    TenantRoleAssignment::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'tenant_membership_id' => $membership->getKey(),
        'tenant_role_id' => $tenantRole->getKey(),
    ]);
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
    $plan = Plan::query()->create(['name' => 'Inventory Test', 'slug' => 'inventory-test', 'status' => 'active']);
    $planVersion = $plan->versions()->create([
        'version' => 1,
        'status' => 'published',
        'display_name' => 'Inventory Test',
        'description' => 'Inventory test plan',
        'monthly_price_idr' => 100000,
        'yearly_price_idr' => 1000000,
        'module_codes' => ['inventory'],
        'entitlements' => ['inventory.basic' => true, 'inventory.transfers' => true, 'inventory.multi_outlet_dashboard' => true],
        'limits' => ['inventory.warehouses_limit' => 1],
        'trial_days' => 0,
        'sort_order' => 0,
        'is_featured' => false,
        'cta_label' => 'Pilih paket',
    ]);
    Subscription::query()->create([
        'tenant_id' => $tenant->getKey(),
        'plan_version_id' => $planVersion->getKey(),
        'created_by_user_id' => $user->getKey(),
        'status' => 'active',
        'billing_interval' => 'monthly',
        'amount_idr' => 100000,
        'currency' => 'IDR',
        'plan_snapshot' => [
            'module_codes' => ['inventory'],
            'entitlements' => ['inventory.basic' => true, 'inventory.transfers' => true, 'inventory.multi_outlet_dashboard' => true],
            'limits' => ['inventory.warehouses_limit' => 1],
        ],
        'current_period_started_at' => now(),
        'current_period_ends_at' => now()->addMonth(),
    ]);
    Auth::login($user);

    return compact('user', 'tenant', 'membership', 'branch', 'warehouse', 'product');
}

function createInventoryReviewer(array $context, array $permissionCodes): User
{
    $reviewer = User::factory()->create(['email_verified_at' => now()]);
    $membership = TenantMembership::factory()->for($context['tenant'])->for($reviewer)->create();
    $tenantRole = TenantRole::factory()->for($context['tenant'])->tenantScoped()->create();
    foreach ($permissionCodes as $code) {
        $permission = Permission::query()->where('code', $code)->firstOrFail();
        $tenantRole->permissions()->attach($permission->getKey(), [
            'tenant_id' => $context['tenant']->getKey(),
            'role_scope' => 'tenant',
        ]);
    }
    TenantRoleAssignment::factory()->create([
        'tenant_id' => $context['tenant']->getKey(),
        'tenant_membership_id' => $membership->getKey(),
        'tenant_role_id' => $tenantRole->getKey(),
    ]);
    $branchRole = TenantRole::factory()->for($context['tenant'])->branchScoped()->create();
    BranchRoleAssignment::factory()->create([
        'tenant_id' => $context['tenant']->getKey(),
        'tenant_membership_id' => $membership->getKey(),
        'branch_id' => $context['branch']->getKey(),
        'tenant_role_id' => $branchRole->getKey(),
    ]);
    WarehouseUserAssignment::query()->create([
        'tenant_id' => $context['tenant']->getKey(),
        'warehouse_id' => $context['warehouse']->getKey(),
        'tenant_membership_id' => $membership->getKey(),
    ]);

    return $reviewer;
}

test('stock posting is idempotent and updates the tenant warehouse balance once', function () {
    $context = createInventoryBranchContext();
    $payload = [
        'warehouse_id' => $context['warehouse']->getKey(),
        'type' => 'opening',
        'idempotency_key' => 'opening-inventory-test-1',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '12.375']],
    ];
    $url = route('tenant.branches.inventory.documents.store', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]);

    $this->post($url, $payload)->assertRedirect();
    $this->post($url, $payload)->assertRedirect();

    expect(StockDocument::query()->where('tenant_id', $context['tenant']->getKey())->count())->toBe(1)
        ->and(InventoryBalance::query()->where('tenant_id', $context['tenant']->getKey())->value('quantity_on_hand'))->toBe('12.375');

    $document = StockDocument::query()->where('tenant_id', $context['tenant']->getKey())->firstOrFail();
    expect(fn () => $document->items()->firstOrFail()->delete())
        ->toThrow(LogicException::class);

    $this->get(route('tenant.branches.inventory.index', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('recentMovements.0.balanceAfter', '12.375'));
});

test('inventory page is branch scoped and an issue with insufficient stock is rejected atomically', function () {
    $context = createInventoryBranchContext();
    $this->get(route('tenant.branches.inventory.index', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('inventory/Index')
        ->has('products.data', 1));

    $this->post(route('tenant.branches.inventory.documents.store', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]), [
        'warehouse_id' => $context['warehouse']->getKey(),
        'type' => 'issue',
        'reason' => 'Test insufficient stock',
        'idempotency_key' => 'issue-inventory-test-1',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '1.000']],
    ])->assertSessionHasErrors('items');

    expect(StockDocument::query()->where('tenant_id', $context['tenant']->getKey())->count())->toBe(0)
        ->and(InventoryBalance::query()->where('tenant_id', $context['tenant']->getKey())->count())->toBe(0);
});

test('CSV products can be previewed with validation and imported after a clean preview', function () {
    $context = createInventoryBranchContext();
    $unitCode = InventoryUnit::query()->where('tenant_id', $context['tenant']->getKey())->value('code');
    $pageUrl = route('tenant.branches.inventory.index', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]);
    $previewUrl = route('tenant.branches.inventory.products.import.preview', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]);
    $csv = "name,sku,barcode,product_category_slug,unit_code,purchase_price_idr,selling_price_idr\nDemo CSV Product,CSV-001,,,$unitCode,10000,15000\n";
    $file = UploadedFile::fake()->createWithContent('products.csv', $csv);

    $this->from($pageUrl)->post($previewUrl, ['file' => $file])->assertRedirect($pageUrl);
    $this->get($pageUrl)->assertInertia(fn (AssertableInertia $page) => $page
        ->component('inventory/Index')
        ->where('csvPreview.total', 1)
        ->where('csvPreview.errors', [])
        ->where('csvPreview.preview.0.sku', 'CSV-001'));

    $file = UploadedFile::fake()->createWithContent('products.csv', $csv);
    $this->post(route('tenant.branches.inventory.products.import', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]), ['file' => $file])->assertRedirect();

    expect(Product::query()->where('tenant_id', $context['tenant']->getKey())->where('sku', 'CSV-001')->exists())->toBeTrue();
});

test('CSV preview shows row errors and prevents import when SKU already exists', function () {
    $context = createInventoryBranchContext();
    $pageUrl = route('tenant.branches.inventory.index', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]);
    $unitCode = InventoryUnit::query()->where('tenant_id', $context['tenant']->getKey())->value('code');
    $file = UploadedFile::fake()->createWithContent(
        'duplicate-products.csv',
        "name,sku,barcode,product_category_slug,unit_code,purchase_price_idr,selling_price_idr\nDuplicate,{$context['product']->sku},,,{$unitCode},100,200\n",
    );

    $this->from($pageUrl)->post(route('tenant.branches.inventory.products.import.preview', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]), ['file' => $file])->assertRedirect($pageUrl);
    $this->get($pageUrl)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('csvPreview.total', 1)
        ->has('csvPreview.errors', 1)
        ->where('csvPreview.preview.0.sku', $context['product']->sku));

    expect(DB::table('products')->where('tenant_id', $context['tenant']->getKey())->count())->toBe(1);
});

test('local demo inventory seeding is scoped to the verified owner and idempotent', function () {
    $owner = User::factory()->create(['email' => 'demo-owner@example.test', 'email_verified_at' => now()]);
    $seeder = app(SeedInventoryDemoData::class);

    $first = $seeder->handle($owner);
    $second = $seeder->handle($owner);

    expect($first['tenant']->getKey())->toBe($second['tenant']->getKey())
        ->and($first['branch']->getKey())->toBe($second['branch']->getKey())
        ->and($first['products'])->toBe(8)
        ->and(DB::table('products')->where('tenant_id', $first['tenant']->getKey())->count())->toBe(8)
        ->and(DB::table('stock_documents')->where('tenant_id', $first['tenant']->getKey())->count())->toBe(3)
        ->and(DB::table('stock_documents')->where('reference', 'DEMO-RECEIPT-001')->value('source_name'))->toBe('Supplier Demo')
        ->and(app(TenantContext::class)->tenantId())->toBeNull();
});

test('inventory adjustment requires a different approver and posts its ledger movement once', function () {
    $context = createInventoryBranchContext();
    $url = route('tenant.branches.inventory.documents.store', ['tenant' => $context['tenant']->slug, 'branch' => $context['branch']->slug]);
    $this->post($url, [
        'warehouse_id' => $context['warehouse']->getKey(),
        'type' => 'opening',
        'idempotency_key' => 'adjustment-opening',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '10']],
    ])->assertRedirect();

    $adjustmentUrl = route('tenant.branches.inventory.adjustments.store', ['tenant' => $context['tenant']->slug, 'branch' => $context['branch']->slug]);
    $payload = [
        'warehouse_id' => $context['warehouse']->getKey(),
        'reason' => 'Broken package',
        'idempotency_key' => 'adjustment-damage-1',
        'items' => [['product_id' => $context['product']->getKey(), 'direction' => 'decrease', 'quantity' => '2']],
    ];
    $this->post($adjustmentUrl, $payload)->assertRedirect();
    $document = DB::table('inventory_control_documents')->where('idempotency_key', 'adjustment-damage-1')->first();
    expect($document->status)->toBe('submitted')
        ->and(InventoryBalance::query()->where('product_id', $context['product']->getKey())->value('quantity_on_hand'))->toBe('10.000');

    $this->from(route('tenant.branches.inventory.controls.index', ['tenant' => $context['tenant']->slug, 'branch' => $context['branch']->slug]))
        ->post(route('tenant.branches.inventory.controls.approve', ['tenant' => $context['tenant']->slug, 'branch' => $context['branch']->slug, 'document' => $document->id]))
        ->assertSessionHasErrors('document');

    $reviewer = createInventoryReviewer($context, ['inventory.adjustments.approve']);
    $this->actingAs($reviewer)
        ->post(route('tenant.branches.inventory.controls.approve', ['tenant' => $context['tenant']->slug, 'branch' => $context['branch']->slug, 'document' => $document->id]))
        ->assertRedirect();

    expect(DB::table('inventory_control_documents')->where('id', $document->id)->value('status'))->toBe('posted')
        ->and(InventoryBalance::query()->where('product_id', $context['product']->getKey())->value('quantity_on_hand'))->toBe('8.000')
        ->and(InventoryMovement::query()->where('movement_type', 'ADJUSTMENT_OUT')->count())->toBe(1)
        ->and(InventoryWorkflowEvent::query()->where('subject_type', 'adjustment')->where('subject_id', $document->id)->pluck('event_type')->all())->toBe(['submitted', 'approved_and_posted']);
});

test('stock opname approval rejects movement after snapshot without changing stock', function () {
    $context = createInventoryBranchContext();
    $base = ['tenant' => $context['tenant']->slug, 'branch' => $context['branch']->slug];
    $this->post(route('tenant.branches.inventory.documents.store', $base), [
        'warehouse_id' => $context['warehouse']->getKey(),
        'type' => 'opening',
        'idempotency_key' => 'opname-opening',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '5']],
    ])->assertRedirect();
    $this->post(route('tenant.branches.inventory.opnames.store', $base), [
        'warehouse_id' => $context['warehouse']->getKey(),
        'reason' => 'Monthly count',
        'idempotency_key' => 'opname-snapshot',
    ])->assertRedirect();
    $document = DB::table('inventory_control_documents')->where('idempotency_key', 'opname-snapshot')->first();
    $this->post(route('tenant.branches.inventory.opnames.submit', [...$base, 'document' => $document->id]), [
        'items' => [['product_id' => $context['product']->getKey(), 'counted_quantity' => '4']],
    ])->assertRedirect();
    $this->post(route('tenant.branches.inventory.documents.store', $base), [
        'warehouse_id' => $context['warehouse']->getKey(),
        'type' => 'receipt',
        'idempotency_key' => 'opname-intervening-receipt',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '2']],
    ])->assertRedirect();

    $reviewer = createInventoryReviewer($context, ['inventory.opnames.approve']);
    $this->actingAs($reviewer)
        ->post(route('tenant.branches.inventory.controls.approve', [...$base, 'document' => $document->id]))
        ->assertSessionHasErrors('document');

    expect(DB::table('inventory_control_documents')->where('id', $document->id)->value('status'))->toBe('submitted')
        ->and(InventoryBalance::query()->where('product_id', $context['product']->getKey())->value('quantity_on_hand'))->toBe('7.000')
        ->and(InventoryMovement::query()->where('movement_type', 'ADJUSTMENT_OUT')->count())->toBe(0);
});

test('business stock transfer removes source on dispatch and adds destination once on receipt', function () {
    $context = createInventoryBranchContext();
    $base = ['tenant' => $context['tenant']->slug, 'branch' => $context['branch']->slug];
    $destination = Warehouse::factory()->for($context['tenant'])->create(['code' => 'INV-DEST']);
    OutletWarehouse::factory()->for($context['tenant'])->create([
        'branch_id' => $context['branch']->getKey(),
        'warehouse_id' => $destination->getKey(),
    ]);
    WarehouseUserAssignment::query()->create([
        'tenant_id' => $context['tenant']->getKey(),
        'warehouse_id' => $destination->getKey(),
        'tenant_membership_id' => $context['membership']->getKey(),
    ]);
    $this->post(route('tenant.branches.inventory.documents.store', $base), [
        'warehouse_id' => $context['warehouse']->getKey(),
        'type' => 'opening',
        'idempotency_key' => 'transfer-opening',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '10']],
    ])->assertRedirect();
    $this->post(route('tenant.branches.inventory.transfers.store', $base), [
        'source_warehouse_id' => $context['warehouse']->getKey(),
        'destination_warehouse_id' => $destination->getKey(),
        'reason' => 'Restock outlet',
        'idempotency_key' => 'transfer-test-1',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '3']],
    ])->assertRedirect();
    $transfer = DB::table('stock_transfers')->where('idempotency_key', 'transfer-test-1')->first();
    $this->assertSame('10.000', InventoryBalance::query()->where('warehouse_id', $context['warehouse']->getKey())->value('quantity_on_hand'));

    $reviewer = createInventoryReviewer($context, ['inventory.transfers.manage']);
    WarehouseUserAssignment::query()->create([
        'tenant_id' => $context['tenant']->getKey(),
        'warehouse_id' => $destination->getKey(),
        'tenant_membership_id' => TenantMembership::query()->where('tenant_id', $context['tenant']->getKey())->where('user_id', $reviewer->getKey())->value('id'),
    ]);
    $this->actingAs($reviewer)
        ->post(route('tenant.branches.inventory.transfers.dispatch', [...$base, 'transfer' => $transfer->id]))
        ->assertRedirect();
    expect(DB::table('stock_transfers')->where('id', $transfer->id)->value('status'))->toBe('in_transit')
        ->and(InventoryBalance::query()->where('warehouse_id', $context['warehouse']->getKey())->value('quantity_on_hand'))->toBe('7.000')
        ->and(InventoryBalance::query()->where('warehouse_id', $destination->getKey())->value('quantity_on_hand'))->toBeNull();

    $this->post(route('tenant.branches.inventory.transfers.receive', [...$base, 'transfer' => $transfer->id]))->assertRedirect();
    $this->post(route('tenant.branches.inventory.transfers.receive', [...$base, 'transfer' => $transfer->id]))->assertSessionHasErrors('transfer');
    expect(DB::table('stock_transfers')->where('id', $transfer->id)->value('status'))->toBe('received')
        ->and(InventoryBalance::query()->where('warehouse_id', $destination->getKey())->value('quantity_on_hand'))->toBe('3.000')
        ->and(InventoryMovement::query()->whereIn('movement_type', ['TRANSFER_OUT', 'TRANSFER_IN'])->count())->toBe(2)
        ->and(InventoryWorkflowEvent::query()->where('subject_type', 'transfer')->where('subject_id', $transfer->id)->pluck('event_type')->all())->toBe(['submitted', 'dispatched', 'received']);
});

test('transfer entitlement is enforced by the server even for a permitted tenant member', function () {
    $context = createInventoryBranchContext();
    $secondWarehouse = Warehouse::factory()->for($context['tenant'])->create(['code' => 'INV-NO-TRANSFER']);
    OutletWarehouse::factory()->for($context['tenant'])->create([
        'branch_id' => $context['branch']->getKey(),
        'warehouse_id' => $secondWarehouse->getKey(),
    ]);
    WarehouseUserAssignment::query()->create([
        'tenant_id' => $context['tenant']->getKey(),
        'warehouse_id' => $secondWarehouse->getKey(),
        'tenant_membership_id' => $context['membership']->getKey(),
    ]);
    Subscription::query()->where('tenant_id', $context['tenant']->getKey())->firstOrFail()->forceFill([
        'plan_snapshot' => [
            'module_codes' => ['inventory'],
            'entitlements' => ['inventory.basic' => true],
            'limits' => ['inventory.warehouses_limit' => 3],
        ],
    ])->save();

    $this->post(route('tenant.branches.inventory.transfers.store', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]), [
        'source_warehouse_id' => $context['warehouse']->getKey(),
        'destination_warehouse_id' => $secondWarehouse->getKey(),
        'reason' => 'Should be denied by plan',
        'idempotency_key' => 'transfer-no-entitlement',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '1']],
    ])->assertForbidden();

    expect(DB::table('stock_transfers')->where('idempotency_key', 'transfer-no-entitlement')->exists())->toBeFalse();
});

test('inventory reports are branch scoped filterable and export formula-safe CSV', function () {
    $context = createInventoryBranchContext();
    $base = ['tenant' => $context['tenant']->slug, 'branch' => $context['branch']->slug];
    $context['product']->forceFill(['name' => '=SUM(1,1)'])->save();
    $this->post(route('tenant.branches.inventory.documents.store', $base), [
        'warehouse_id' => $context['warehouse']->getKey(),
        'type' => 'opening',
        'reference' => '=malicious-reference',
        'idempotency_key' => 'reports-opening',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '3']],
    ])->assertRedirect();

    $this->get(route('tenant.branches.inventory.reports.index', $base))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('inventory/Reports/Index')
            ->has('movements.data', 1)
            ->where('balances.0.quantity', '3.000'));
    $this->get(route('tenant.branches.inventory.reports.index', [...$base, 'warehouse_id' => 99999]))->assertNotFound();
    $response = $this->get(route('tenant.branches.inventory.reports.export', $base));
    $response->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    expect($response->streamedContent())
        ->toContain("'=SUM(1,1)")
        ->toContain("'=malicious-reference");
    $balanceExport = $this->get(route('tenant.branches.inventory.reports.balances.export', $base));
    $balanceExport->assertOk();
    expect($balanceExport->streamedContent())
        ->toContain("'=SUM(1,1)")
        ->toContain('3.000');
});

test('multi-outlet dashboard requires its plan entitlement and tenant permission', function () {
    $context = createInventoryBranchContext();
    $this->post(route('tenant.branches.inventory.documents.store', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]), [
        'warehouse_id' => $context['warehouse']->getKey(),
        'type' => 'opening',
        'idempotency_key' => 'dashboard-opening',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '4']],
    ])->assertRedirect();
    $secondBranch = Branch::factory()->for($context['tenant'])->create(['name' => 'Outlet Kedua']);
    $branchRole = TenantRole::factory()->for($context['tenant'])->branchScoped()->create();
    BranchRoleAssignment::factory()->create([
        'tenant_id' => $context['tenant']->getKey(),
        'tenant_membership_id' => $context['membership']->getKey(),
        'branch_id' => $secondBranch->getKey(),
        'tenant_role_id' => $branchRole->getKey(),
    ]);
    $secondWarehouse = Warehouse::factory()->for($context['tenant'])->create(['code' => 'DASHBOARD-SECOND']);
    OutletWarehouse::factory()->for($context['tenant'])->create([
        'branch_id' => $secondBranch->getKey(),
        'warehouse_id' => $secondWarehouse->getKey(),
    ]);
    WarehouseUserAssignment::query()->create([
        'tenant_id' => $context['tenant']->getKey(),
        'warehouse_id' => $secondWarehouse->getKey(),
        'tenant_membership_id' => $context['membership']->getKey(),
    ]);
    app(TenantContext::class)->resolveBranch($secondBranch);
    $this->post(route('tenant.branches.inventory.documents.store', [
        'tenant' => $context['tenant']->slug,
        'branch' => $secondBranch->slug,
    ]), [
        'warehouse_id' => $secondWarehouse->getKey(),
        'type' => 'opening',
        'idempotency_key' => 'dashboard-second-opening',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '7']],
    ])->assertRedirect();
    app(TenantContext::class)->resolveBranch($context['branch']);
    $url = route('tenant.inventory.dashboard', ['tenant' => $context['tenant']->slug]);
    $this->get($url)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('inventory/Dashboard/Tenant')
            ->has('outletSummary', 2)
            ->has('balances', 2));

    Subscription::query()->where('tenant_id', $context['tenant']->getKey())->firstOrFail()->forceFill([
        'plan_snapshot' => [
            'module_codes' => ['inventory'],
            'entitlements' => ['inventory.basic' => true],
            'limits' => ['inventory.warehouses_limit' => 3],
        ],
    ])->save();
    $this->get($url)->assertForbidden();
});

test('warehouse access can only be assigned to an active member of the current outlet', function () {
    $context = createInventoryBranchContext();
    $member = User::factory()->create(['email_verified_at' => now()]);
    $membership = TenantMembership::factory()->for($context['tenant'])->for($member)->create();
    $branchRole = TenantRole::factory()->for($context['tenant'])->branchScoped()->create();
    BranchRoleAssignment::factory()->create([
        'tenant_id' => $context['tenant']->getKey(),
        'tenant_membership_id' => $membership->getKey(),
        'branch_id' => $context['branch']->getKey(),
        'tenant_role_id' => $branchRole->getKey(),
    ]);
    $url = route('tenant.branches.inventory.warehouses.members.store', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
        'warehouse' => $context['warehouse']->getKey(),
    ]);

    $this->post($url, ['tenant_membership_id' => $membership->getKey()])->assertRedirect();
    expect(WarehouseUserAssignment::query()
        ->where('tenant_id', $context['tenant']->getKey())
        ->where('warehouse_id', $context['warehouse']->getKey())
        ->where('tenant_membership_id', $membership->getKey())
        ->exists())->toBeTrue();

    $this->delete(route('tenant.branches.inventory.warehouses.members.destroy', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
        'warehouse' => $context['warehouse']->getKey(),
        'membership' => $membership->getKey(),
    ]))->assertRedirect();

    expect(WarehouseUserAssignment::query()
        ->where('tenant_id', $context['tenant']->getKey())
        ->where('warehouse_id', $context['warehouse']->getKey())
        ->where('tenant_membership_id', $membership->getKey())
        ->exists())->toBeFalse();
});

test('a branch member without warehouse assignment cannot post stock into that warehouse', function () {
    $context = createInventoryBranchContext();
    $member = User::factory()->create(['email_verified_at' => now()]);
    $membership = TenantMembership::factory()->for($context['tenant'])->for($member)->create();
    $tenantRole = TenantRole::factory()->for($context['tenant'])->tenantScoped()->create();
    foreach (['inventory.read', 'inventory.stocks.post'] as $code) {
        $permission = Permission::query()->where('code', $code)->firstOrFail();
        $tenantRole->permissions()->attach($permission->getKey(), [
            'tenant_id' => $context['tenant']->getKey(),
            'role_scope' => 'tenant',
        ]);
    }
    TenantRoleAssignment::factory()->create([
        'tenant_id' => $context['tenant']->getKey(),
        'tenant_membership_id' => $membership->getKey(),
        'tenant_role_id' => $tenantRole->getKey(),
    ]);
    $branchRole = TenantRole::factory()->for($context['tenant'])->branchScoped()->create();
    BranchRoleAssignment::factory()->create([
        'tenant_id' => $context['tenant']->getKey(),
        'tenant_membership_id' => $membership->getKey(),
        'branch_id' => $context['branch']->getKey(),
        'tenant_role_id' => $branchRole->getKey(),
    ]);
    Auth::login($member);

    $this->post(route('tenant.branches.inventory.documents.store', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]), [
        'warehouse_id' => $context['warehouse']->getKey(),
        'type' => 'opening',
        'idempotency_key' => 'unassigned-warehouse-post',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '1.000']],
    ])->assertNotFound();

    expect(DB::table('stock_documents')->where('tenant_id', $context['tenant']->getKey())->count())->toBe(0);
});

test('inventory writes are denied when the active subscription lacks the inventory entitlement', function () {
    $context = createInventoryBranchContext();
    $subscription = Subscription::query()->where('tenant_id', $context['tenant']->getKey())->firstOrFail();
    $snapshot = $subscription->plan_snapshot;
    $snapshot['entitlements']['inventory.basic'] = false;
    $subscription->update(['plan_snapshot' => $snapshot]);

    $this->post(route('tenant.branches.inventory.documents.store', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]), [
        'warehouse_id' => $context['warehouse']->getKey(),
        'type' => 'opening',
        'idempotency_key' => 'missing-inventory-entitlement',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '1.000']],
    ])->assertForbidden();

    expect(DB::table('stock_documents')->where('tenant_id', $context['tenant']->getKey())->count())->toBe(0);
});

test('warehouse archive preserves history and requires a replacement for the outlet default', function () {
    $context = createInventoryBranchContext();
    $replacement = Warehouse::factory()->for($context['tenant'])->create(['code' => 'WH-REPLACEMENT']);
    OutletWarehouse::query()->create([
        'tenant_id' => $context['tenant']->getKey(),
        'branch_id' => $context['branch']->getKey(),
        'warehouse_id' => $replacement->getKey(),
        'is_default' => false,
    ]);

    $this->post(route('tenant.branches.inventory.warehouses.archive', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
        'warehouse' => $context['warehouse']->getKey(),
    ]))->assertRedirect();

    expect($context['warehouse']->fresh()->status)->toBe('inactive')
        ->and(OutletWarehouse::query()->where('warehouse_id', $replacement->getKey())->value('is_default'))->toBeTrue();
});

test('category updates work and unit precision cannot change after products use the unit', function () {
    $context = createInventoryBranchContext();
    $category = ProductCategory::query()->create([
        'tenant_id' => $context['tenant']->getKey(),
        'name' => 'Old category',
        'slug' => 'old-category',
        'status' => 'active',
    ]);
    $this->put(route('tenant.branches.inventory.categories.update', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
        'category' => $category->getKey(),
    ]), ['name' => 'Updated category', 'slug' => 'updated-category'])->assertRedirect();

    $unit = $context['product']->unit;
    $this->put(route('tenant.branches.inventory.units.update', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
        'unit' => $unit->getKey(),
    ]), ['code' => $unit->code, 'name' => 'Updated unit', 'decimal_places' => 0])->assertSessionHasErrors('decimal_places');

    expect($category->fresh()->name)->toBe('Updated category')
        ->and($unit->fresh()->name)->not->toBe('Updated unit');
});

test('stock threshold marks a low balance in the current branch warehouse', function () {
    $context = createInventoryBranchContext();
    app(PostStockDocument::class)->handle(
        $context['tenant'],
        $context['user'],
        $context['warehouse'],
        StockDocumentType::Opening,
        [['product_id' => $context['product']->getKey(), 'quantity' => '4.000']],
        'threshold-opening-test',
    );
    $this->post(route('tenant.branches.inventory.thresholds.store', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]), [
        'warehouse_id' => $context['warehouse']->getKey(),
        'product_id' => $context['product']->getKey(),
        'minimum_quantity' => '5.000',
    ])->assertRedirect();

    $this->get(route('tenant.branches.inventory.index', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('lowStock.0.sku', $context['product']->sku)
        ->where('lowStock.0.minimumQuantity', '5.000'));
});
