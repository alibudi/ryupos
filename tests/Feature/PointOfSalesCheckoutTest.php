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
use App\Models\Modules\Inventory\Models\InventoryUnit;
use App\Models\Modules\Inventory\Models\OutletWarehouse;
use App\Models\Modules\Inventory\Models\Product;
use App\Models\Modules\Inventory\Models\StockDocument;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Models\Modules\Inventory\Models\WarehouseUserAssignment;
use App\Models\Modules\Platform\Models\Plan;
use App\Models\Modules\Platform\Models\PlatformAdministrator;
use App\Models\Modules\PointOfSales\Models\PosCashMovement;
use App\Models\Modules\PointOfSales\Models\PosRegister;
use App\Models\Modules\PointOfSales\Models\PosSale;
use App\Models\Modules\PointOfSales\Models\PosSaleReturn;
use App\Models\Modules\Subscription\Models\Subscription;
use App\Models\User;
use App\Modules\Inventory\Actions\PostStockDocument;
use App\Modules\Inventory\Enums\StockDocumentType;
use App\Modules\PointOfSales\Actions\OpenRegisterShift;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia;

function createPosCheckoutContext(array $additionalPermissions = []): array
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $tenant = Tenant::factory()->create();
    $membership = TenantMembership::factory()->for($tenant)->for($user)->create();
    $branch = Branch::factory()->for($tenant)->create();
    $branchRole = TenantRole::factory()->for($tenant)->branchScoped()->create();
    $tenantScopedRole = null;
    foreach (array_unique([
        'dashboard.read', 'pos.read', 'pos.shifts.open', 'pos.checkout', 'pos.registers.manage',
        ...$additionalPermissions,
    ]) as $code) {
        $permission = Permission::query()->where('code', $code)->firstOrFail();
        if ($permission->scope === 'tenant') {
            $tenantScopedRole ??= TenantRole::factory()->for($tenant)->tenantScoped()->create();
            $tenantScopedRole->permissions()->attach($permission->getKey(), [
                'tenant_id' => $tenant->getKey(),
                'role_scope' => 'tenant',
            ]);
        } else {
            $branchRole->permissions()->attach($permission->getKey(), [
                'tenant_id' => $tenant->getKey(),
                'role_scope' => 'branch',
            ]);
        }
    }
    BranchRoleAssignment::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'tenant_membership_id' => $membership->getKey(),
        'branch_id' => $branch->getKey(),
        'tenant_role_id' => $branchRole->getKey(),
    ]);
    if ($tenantScopedRole !== null) {
        TenantRoleAssignment::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'tenant_membership_id' => $membership->getKey(),
            'tenant_role_id' => $tenantScopedRole->getKey(),
        ]);
    }
    app(TenantContext::class)->resolveTenant($tenant, $membership, $user);
    app(TenantContext::class)->resolveBranch($branch);
    $warehouse = Warehouse::factory()->for($tenant)->create();
    OutletWarehouse::query()->create([
        'tenant_id' => $tenant->getKey(),
        'branch_id' => $branch->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'is_default' => true,
    ]);
    WarehouseUserAssignment::query()->create([
        'tenant_id' => $tenant->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'tenant_membership_id' => $membership->getKey(),
    ]);
    $unit = InventoryUnit::factory()->for($tenant)->create(['decimal_places' => 0]);
    $product = Product::factory()->for($tenant)->create([
        'inventory_unit_id' => $unit->getKey(),
        'selling_price_idr' => 12500,
    ]);
    $register = PosRegister::query()->create([
        'tenant_id' => $tenant->getKey(),
        'branch_id' => $branch->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'code' => 'KASIR-01',
        'name' => 'Kasir Utama',
        'status' => 'active',
    ]);
    $plan = Plan::query()->create(['name' => 'POS Test', 'slug' => 'pos-test', 'status' => 'active']);
    $version = $plan->versions()->create([
        'version' => 1,
        'status' => 'published',
        'display_name' => 'POS Test',
        'description' => 'POS test plan',
        'monthly_price_idr' => 100000,
        'yearly_price_idr' => 1000000,
        'module_codes' => ['inventory', 'point_of_sales'],
        'entitlements' => ['inventory.basic' => true, 'point_of_sales.checkout' => true],
        'limits' => [],
        'trial_days' => 0,
        'sort_order' => 0,
        'is_featured' => false,
        'cta_label' => 'Pilih paket',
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
            'module_codes' => ['inventory', 'point_of_sales'],
            'entitlements' => ['inventory.basic' => true, 'point_of_sales.checkout' => true],
            'limits' => [],
        ],
        'current_period_started_at' => now(),
        'current_period_ends_at' => now()->addMonth(),
    ]);
    Auth::login($user);
    app(TenantContext::class)->resolveTenant($tenant, $membership, $user);
    app(TenantContext::class)->resolveBranch($branch);

    return compact('user', 'tenant', 'membership', 'branch', 'warehouse', 'product', 'register');
}

function seedPosOpeningStock(array $context, string $quantity = '10'): StockDocument
{
    return app(PostStockDocument::class)->handle(
        $context['tenant'],
        $context['user'],
        $context['warehouse'],
        StockDocumentType::Opening,
        [['product_id' => $context['product']->getKey(), 'quantity' => $quantity]],
        'opening-pos-test-'.fake()->unique()->numerify('####'),
    );
}

function openPosShift(array $context): void
{
    app(OpenRegisterShift::class)->handle($context['tenant'], $context['user'], $context['register']->getKey(), 50000);
}

test('cashier completes a sale atomically and a repeated idempotency key returns the same sale', function () {
    $context = createPosCheckoutContext();
    seedPosOpeningStock($context);
    openPosShift($context);
    $url = route('tenant.branches.pos.checkout', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]);
    $payload = [
        'shift_id' => $context['register']->shifts()->firstOrFail()->getKey(),
        'idempotency_key' => 'pos-checkout-repeatable-001',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '2']],
        'payment_method' => 'cash',
        'cash_received_idr' => 30000,
    ];

    $first = $this->post($url, $payload)->assertRedirect();
    $second = $this->post($url, $payload)->assertRedirect();

    expect(PosSale::query()->where('tenant_id', $context['tenant']->getKey())->count())->toBe(1)
        ->and(InventoryBalance::query()->where('tenant_id', $context['tenant']->getKey())->value('quantity_on_hand'))->toBe('8.000')
        ->and($context['register']->shifts()->firstOrFail()->fresh()->expected_closing_cash_idr)->toBe(75000)
        ->and($first->headers->get('Location'))->toBe($second->headers->get('Location'));
});

test('insufficient stock rolls back the sale, payment, and inventory posting', function () {
    $context = createPosCheckoutContext();
    seedPosOpeningStock($context, '1');
    openPosShift($context);
    $url = route('tenant.branches.pos.checkout', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]);

    $this->post($url, [
        'shift_id' => $context['register']->shifts()->firstOrFail()->getKey(),
        'idempotency_key' => 'pos-checkout-stock-failure-001',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '2']],
        'payment_method' => 'cash',
        'cash_received_idr' => 30000,
    ])->assertSessionHasErrors('items');

    expect(PosSale::query()->where('tenant_id', $context['tenant']->getKey())->count())->toBe(0)
        ->and(InventoryBalance::query()->where('tenant_id', $context['tenant']->getKey())->value('quantity_on_hand'))->toBe('1.000')
        ->and($context['register']->shifts()->firstOrFail()->fresh()->expected_closing_cash_idr)->toBe(50000);
});

test('reusing an idempotency key with a changed payload is rejected', function () {
    $context = createPosCheckoutContext();
    seedPosOpeningStock($context);
    openPosShift($context);
    $url = route('tenant.branches.pos.checkout', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]);
    $payload = [
        'shift_id' => $context['register']->shifts()->firstOrFail()->getKey(),
        'idempotency_key' => 'pos-checkout-key-payload-001',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '1']],
        'payment_method' => 'cash',
        'cash_received_idr' => 15000,
    ];
    $this->post($url, $payload)->assertRedirect();

    $payload['items'][0]['quantity'] = '2';
    $payload['cash_received_idr'] = 30000;
    $this->post($url, $payload)->assertSessionHasErrors('idempotency_key');

    expect(PosSale::query()->where('tenant_id', $context['tenant']->getKey())->count())->toBe(1)
        ->and(InventoryBalance::query()->where('tenant_id', $context['tenant']->getKey())->value('quantity_on_hand'))->toBe('9.000');
});

test('non-cash payments require cashier confirmation', function () {
    $context = createPosCheckoutContext();
    seedPosOpeningStock($context);
    openPosShift($context);
    $this->post(route('tenant.branches.pos.checkout', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]), [
        'shift_id' => $context['register']->shifts()->firstOrFail()->getKey(),
        'idempotency_key' => 'pos-checkout-unconfirmed-001',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '1']],
        'payment_method' => 'qris',
        'payment_confirmed' => false,
    ])->assertSessionHasErrors('payment_confirmed');

    expect(PosSale::query()->where('tenant_id', $context['tenant']->getKey())->count())->toBe(0);
});

test('verified manual non-cash payment is recorded without affecting the cash drawer', function () {
    $context = createPosCheckoutContext();
    seedPosOpeningStock($context);
    openPosShift($context);
    $this->post(route('tenant.branches.pos.checkout', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]), [
        'shift_id' => $context['register']->shifts()->firstOrFail()->getKey(),
        'idempotency_key' => 'pos-checkout-qris-confirmed-001',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '1']],
        'payment_method' => 'qris',
        'payment_confirmed' => true,
        'payment_reference' => 'QR-TEST-001',
    ])->assertRedirect();

    $sale = PosSale::query()->where('tenant_id', $context['tenant']->getKey())->with('payments')->firstOrFail();
    expect($sale->payments->first()->method)->toBe('qris')
        ->and($sale->payments->first()->reference)->toBe('QR-TEST-001')
        ->and($context['register']->shifts()->firstOrFail()->fresh()->expected_closing_cash_idr)->toBe(50000);
});

test('manager discount and product tax are calculated by the server and snapshotted per item', function () {
    $context = createPosCheckoutContext();
    seedPosOpeningStock($context);
    openPosShift($context);
    $context['product']->forceFill(['tax_rate_basis_points' => 1100])->save();
    $assignment = BranchRoleAssignment::query()
        ->where('tenant_membership_id', $context['membership']->getKey())
        ->where('branch_id', $context['branch']->getKey())
        ->firstOrFail();
    $discountPermission = Permission::query()->where('code', 'pos.discounts.apply')->firstOrFail();
    $assignment->role->permissions()->attach($discountPermission->getKey(), [
        'tenant_id' => $context['tenant']->getKey(),
        'role_scope' => 'branch',
    ]);

    $this->post(route('tenant.branches.pos.checkout', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]), [
        'shift_id' => $context['register']->shifts()->firstOrFail()->getKey(),
        'idempotency_key' => 'pos-checkout-discount-tax-001',
        'items' => [[
            'product_id' => $context['product']->getKey(),
            'quantity' => '2',
            'discount_idr' => 1000,
        ]],
        'payment_method' => 'cash',
        'cash_received_idr' => 26640,
    ])->assertRedirect();

    $sale = PosSale::query()->where('tenant_id', $context['tenant']->getKey())->with('items')->firstOrFail();
    expect($sale->subtotal_idr)->toBe(25000)
        ->and($sale->discount_idr)->toBe(1000)
        ->and($sale->tax_idr)->toBe(2640)
        ->and($sale->total_idr)->toBe(26640)
        ->and($sale->items->first()->discount_idr)->toBe(1000)
        ->and($sale->items->first()->tax_idr)->toBe(2640)
        ->and($sale->items->first()->tax_rate_basis_points)->toBe(1100);
});

test('cashier cannot apply an item discount without the branch permission', function () {
    $context = createPosCheckoutContext();
    seedPosOpeningStock($context);
    openPosShift($context);

    $this->post(route('tenant.branches.pos.checkout', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]), [
        'shift_id' => $context['register']->shifts()->firstOrFail()->getKey(),
        'idempotency_key' => 'pos-checkout-discount-denied-001',
        'items' => [[
            'product_id' => $context['product']->getKey(),
            'quantity' => '1',
            'discount_idr' => 100,
        ]],
        'payment_method' => 'cash',
        'cash_received_idr' => 12400,
    ])->assertForbidden();

    expect(PosSale::query()->where('tenant_id', $context['tenant']->getKey())->count())->toBe(0)
        ->and(InventoryBalance::query()->where('tenant_id', $context['tenant']->getKey())->value('quantity_on_hand'))->toBe('10.000');
});

test('manager returns one eligible unit idempotently and refunds through the original cash method', function () {
    $context = createPosCheckoutContext(['pos.returns.manage', 'inventory.stocks.post']);
    seedPosOpeningStock($context);
    openPosShift($context);
    $this->post(route('tenant.branches.pos.checkout', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]), [
        'shift_id' => $context['register']->shifts()->firstOrFail()->getKey(),
        'idempotency_key' => 'pos-phase7-return-sale-001',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '2']],
        'payment_method' => 'cash',
        'cash_received_idr' => 25000,
    ])->assertRedirect();
    $sale = PosSale::query()->where('tenant_id', $context['tenant']->getKey())->with('items')->firstOrFail();
    $payload = [
        'reason' => 'Customer returned an unopened item',
        'idempotency_key' => 'ab6da24c-a27c-4e37-82db-61d5d6355011',
        'items' => [[
            'sale_item_id' => $sale->items->first()->getKey(),
            'quantity' => '1',
            'restock' => true,
        ]],
    ];
    $url = route('tenant.branches.pos.sales.returns.store', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
        'sale' => $sale->getKey(),
    ]);

    $firstResponse = $this->post($url, $payload)->assertRedirect();
    $secondResponse = $this->post($url, $payload)->assertRedirect();
    $saleReturn = PosSaleReturn::query()->where('tenant_id', $context['tenant']->getKey())->with('items')->firstOrFail();

    expect(PosSaleReturn::query()->where('tenant_id', $context['tenant']->getKey())->count())->toBe(1)
        ->and($saleReturn->refund_method)->toBe('cash')
        ->and($saleReturn->refund_amount_idr)->toBe(12500)
        ->and($saleReturn->items->first()->restocked)->toBeTrue()
        ->and(InventoryBalance::query()->where('tenant_id', $context['tenant']->getKey())->value('quantity_on_hand'))->toBe('9.000')
        ->and(PosCashMovement::query()->where('tenant_id', $context['tenant']->getKey())->where('kind', 'refund')->count())->toBe(1)
        ->and($context['register']->shifts()->firstOrFail()->fresh()->expected_closing_cash_idr)->toBe(62500)
        ->and($firstResponse->headers->get('Location'))->toBe($secondResponse->headers->get('Location'));
});

test('cumulative sale item returns cannot exceed the sold quantity', function () {
    $context = createPosCheckoutContext(['pos.returns.manage', 'inventory.stocks.post']);
    seedPosOpeningStock($context);
    openPosShift($context);
    $this->post(route('tenant.branches.pos.checkout', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]), [
        'shift_id' => $context['register']->shifts()->firstOrFail()->getKey(),
        'idempotency_key' => 'pos-phase7-over-return-sale-001',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '1']],
        'payment_method' => 'cash',
        'cash_received_idr' => 12500,
    ])->assertRedirect();
    $sale = PosSale::query()->where('tenant_id', $context['tenant']->getKey())->with('items')->firstOrFail();
    $url = route('tenant.branches.pos.sales.returns.store', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
        'sale' => $sale->getKey(),
    ]);
    $basePayload = [
        'reason' => 'Product return',
        'items' => [[
            'sale_item_id' => $sale->items->first()->getKey(),
            'quantity' => '1',
            'restock' => false,
        ]],
    ];
    $this->post($url, [...$basePayload, 'idempotency_key' => 'bc6da24c-a27c-4e37-82db-61d5d6355011'])->assertRedirect();
    $this->post($url, [...$basePayload, 'idempotency_key' => 'cc6da24c-a27c-4e37-82db-61d5d6355011'])
        ->assertSessionHasErrors('items');

    expect(PosSaleReturn::query()->where('tenant_id', $context['tenant']->getKey())->count())->toBe(1)
        ->and($context['register']->shifts()->firstOrFail()->fresh()->expected_closing_cash_idr)->toBe(50000);
});

test('non-cash refund follows the original method and requires manual refund confirmation', function () {
    $context = createPosCheckoutContext(['pos.returns.manage']);
    seedPosOpeningStock($context);
    openPosShift($context);
    $this->post(route('tenant.branches.pos.checkout', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]), [
        'shift_id' => $context['register']->shifts()->firstOrFail()->getKey(),
        'idempotency_key' => 'pos-phase7-qris-sale-001',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '1']],
        'payment_method' => 'qris',
        'payment_confirmed' => true,
        'payment_reference' => 'QR-SALE-001',
    ])->assertRedirect();
    $sale = PosSale::query()->where('tenant_id', $context['tenant']->getKey())->with('items')->firstOrFail();
    $url = route('tenant.branches.pos.sales.returns.store', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
        'sale' => $sale->getKey(),
    ]);
    $payload = [
        'reason' => 'Customer requested a refund',
        'idempotency_key' => 'dc6da24c-a27c-4e37-82db-61d5d6355011',
        'refund_reference' => 'QR-REFUND-001',
        'items' => [[
            'sale_item_id' => $sale->items->first()->getKey(),
            'quantity' => '1',
            'restock' => false,
        ]],
    ];
    $this->post($url, $payload)->assertSessionHasErrors('payment_confirmed');
    $this->post($url, [...$payload, 'payment_confirmed' => true])->assertRedirect();

    $saleReturn = PosSaleReturn::query()->where('tenant_id', $context['tenant']->getKey())->firstOrFail();
    expect($saleReturn->refund_method)->toBe('qris')
        ->and($saleReturn->refund_reference)->toBe('QR-REFUND-001')
        ->and(PosCashMovement::query()->where('tenant_id', $context['tenant']->getKey())->count())->toBe(0)
        ->and($context['register']->shifts()->firstOrFail()->fresh()->expected_closing_cash_idr)->toBe(50000);
});

test('cash movement idempotency and shift close reconciliation update cash once', function () {
    $context = createPosCheckoutContext(['pos.cash.movements.manage', 'pos.shifts.close']);
    seedPosOpeningStock($context);
    openPosShift($context);
    $shift = $context['register']->shifts()->firstOrFail();
    $url = route('tenant.branches.pos.cash_movements.store', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]);
    $cashIn = [
        'shift_id' => $shift->getKey(),
        'kind' => 'cash_in',
        'amount_idr' => 10000,
        'reason' => 'Float replenishment',
        'idempotency_key' => 'dd6da24c-a27c-4e37-82db-61d5d6355011',
    ];
    $this->post($url, $cashIn)->assertRedirect();
    $this->post($url, $cashIn)->assertRedirect();
    $this->post($url, [
        ...$cashIn,
        'kind' => 'cash_out',
        'amount_idr' => 15000,
        'idempotency_key' => 'ed6da24c-a27c-4e37-82db-61d5d6355011',
    ])->assertRedirect();
    $this->post($url, [
        ...$cashIn,
        'kind' => 'cash_out',
        'amount_idr' => 50000,
        'idempotency_key' => 'fd6da24c-a27c-4e37-82db-61d5d6355011',
    ])->assertSessionHasErrors('amount_idr');

    $this->post(route('tenant.branches.pos.shifts.close', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
        'shift' => $shift->getKey(),
    ]), ['counted_closing_cash_idr' => 47000])->assertRedirect();
    $this->post(route('tenant.branches.pos.checkout', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]), [
        'shift_id' => $shift->getKey(),
        'idempotency_key' => 'closed-shift-checkout-001',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '1']],
        'payment_method' => 'cash',
        'cash_received_idr' => 12500,
    ])->assertNotFound();

    expect(PosCashMovement::query()->where('tenant_id', $context['tenant']->getKey())->count())->toBe(2)
        ->and(PosSale::query()->where('tenant_id', $context['tenant']->getKey())->count())->toBe(0)
        ->and($shift->fresh()->status)->toBe('closed')
        ->and($shift->fresh()->expected_closing_cash_idr)->toBe(45000)
        ->and($shift->fresh()->closing_variance_idr)->toBe(2000);
});

test('POS returns and reports require their specific branch permissions', function () {
    $context = createPosCheckoutContext();
    $routeArgs = ['tenant' => $context['tenant']->slug, 'branch' => $context['branch']->slug];

    $this->get(route('tenant.branches.pos.reports.index', $routeArgs))->assertForbidden();
    $this->post(route('tenant.branches.pos.sales.returns.store', [...$routeArgs, 'sale' => 1]), [])
        ->assertForbidden();
});

test('POS report nets returns before tax and CSV export neutralizes spreadsheet formulas', function () {
    $context = createPosCheckoutContext(['pos.returns.manage', 'pos.reports.read', 'pos.shifts.close']);
    seedPosOpeningStock($context);
    openPosShift($context);
    $this->post(route('tenant.branches.pos.checkout', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]), [
        'shift_id' => $context['register']->shifts()->firstOrFail()->getKey(),
        'idempotency_key' => 'pos-phase7-report-sale-001',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '1']],
        'payment_method' => 'cash',
        'cash_received_idr' => 12500,
    ])->assertRedirect();
    $sale = PosSale::query()->where('tenant_id', $context['tenant']->getKey())->with('items')->firstOrFail();
    $this->post(route('tenant.branches.pos.sales.returns.store', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
        'sale' => $sale->getKey(),
    ]), [
        'reason' => 'Return for report test',
        'idempotency_key' => '0d6da24c-a27c-4e37-82db-61d5d6355011',
        'items' => [[
            'sale_item_id' => $sale->items->first()->getKey(),
            'quantity' => '1',
            'restock' => false,
        ]],
    ])->assertSessionHasNoErrors()->assertRedirect();
    $context['register']->forceFill(['name' => '=HYPERLINK("https://example.test")'])->save();
    $shift = $context['register']->shifts()->firstOrFail();
    $this->post(route('tenant.branches.pos.shifts.close', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
        'shift' => $shift->getKey(),
    ]), ['counted_closing_cash_idr' => 50000])->assertRedirect();
    $routeArgs = ['tenant' => $context['tenant']->slug, 'branch' => $context['branch']->slug];

    $this->get(route('tenant.branches.pos.reports.index', $routeArgs))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('pos/Reports/Index')
            ->where('summary.grossSalesIdr', 12500)
            ->where('summary.returnsBeforeTaxIdr', 12500)
            ->where('summary.netSalesIdr', 0)
            ->where('summary.refundsIdr', 12500)
            ->where('paymentMethods.0.salesAmountIdr', 12500)
            ->where('paymentMethods.0.refundAmountIdr', 12500)
            ->where('products.0.soldQuantity', '1.000')
            ->where('products.0.returnedQuantity', '1.000')
            ->where('shifts.0.expectedCashIdr', 50000)
            ->where('shifts.0.varianceIdr', 0));

    $csvResponse = $this->get(route('tenant.branches.pos.reports.export', $routeArgs))->assertOk();
    expect($csvResponse->streamedContent())->toContain("'=HYPERLINK")->toContain('shift_close');
});

test('POS terminal searches tenant products and reports the register shift state', function () {
    $context = createPosCheckoutContext();
    $response = $this->get(route('tenant.branches.pos.index', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
        'search' => $context['product']->sku,
    ]));

    $response->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('pos/Terminal')
        ->has('registers', 1)
        ->has('products', 1)
        ->where('products.0.id', $context['product']->getKey())
        ->where('navigation.contextName', $context['tenant']->name.' · '.$context['branch']->name)
        ->has('navigation.groups.0.items', 4)
        ->where('activeShift', null));
});

test('tenant dashboard shows only permissioned outlet summaries and links', function () {
    $context = createPosCheckoutContext(['inventory.read']);
    seedPosOpeningStock($context);
    openPosShift($context);

    $this->get(route('tenant.branches.dashboard', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Dashboard')
        ->where('overview.inventory.productCount', 1)
        ->where('overview.inventory.stockLineCount', 1)
        ->where('overview.pos.openShiftCount', 1)
        ->has('navigation.groups.0.items', 6)
        ->where('navigation.groups.0.items.0.title', 'Ringkasan outlet'));
});

test('tenant dashboard is denied when the active branch role lacks dashboard permission', function () {
    $context = createPosCheckoutContext();
    $dashboardPermission = Permission::query()->where('code', 'dashboard.read')->firstOrFail();
    $branchRole = BranchRoleAssignment::query()
        ->where('tenant_id', $context['tenant']->getKey())
        ->where('tenant_membership_id', $context['membership']->getKey())
        ->firstOrFail()->role;
    $branchRole->permissions()->detach($dashboardPermission->getKey());

    $this->get(route('tenant.branches.dashboard', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]))->assertForbidden();
});

test('global dashboard lists only assigned workspaces with dashboard permission', function () {
    $context = createPosCheckoutContext();
    app(TenantContext::class)->clear();

    $this->get(route('dashboard'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Dashboard')
        ->where('navigation.groups.0.title', 'Workspace')
        ->where('navigation.groups.0.items.0.title', $context['tenant']->name.' · '.$context['branch']->name)
        ->where('navigation.groups.0.items.0.href', route('tenant.branches.dashboard', [
            'tenant' => $context['tenant']->slug,
            'branch' => $context['branch']->slug,
        ])));
});

test('pilot owner completes inventory setup, POS sale, return, and reporting journey', function () {
    $context = createPosCheckoutContext([
        'inventory.read', 'inventory.stocks.post', 'pos.returns.manage', 'pos.reports.read',
    ]);
    seedPosOpeningStock($context, '10');

    $dashboardUrl = route('tenant.branches.dashboard', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]);
    $inventoryUrl = route('tenant.branches.inventory.index', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]);
    $posUrl = route('tenant.branches.pos.index', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]);

    $this->get($dashboardUrl)->assertOk();
    $this->get($inventoryUrl)->assertOk();
    $this->get($posUrl)->assertOk();
    openPosShift($context);

    $this->post(route('tenant.branches.pos.checkout', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]), [
        'shift_id' => $context['register']->shifts()->firstOrFail()->getKey(),
        'idempotency_key' => 'pilot-journey-sale-001',
        'items' => [['product_id' => $context['product']->getKey(), 'quantity' => '2']],
        'payment_method' => 'cash',
        'cash_received_idr' => 25000,
    ])->assertRedirect();

    $sale = PosSale::query()->where('tenant_id', $context['tenant']->getKey())->with('items')->firstOrFail();
    $this->get(route('tenant.branches.pos.sales.show', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
        'sale' => $sale->getKey(),
    ]))->assertOk();
    $this->post(route('tenant.branches.pos.sales.returns.store', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
        'sale' => $sale->getKey(),
    ]), [
        'reason' => 'Pilot journey return',
        'idempotency_key' => '0e83b35e-8292-44d1-9410-223acd3b1028',
        'items' => [[
            'sale_item_id' => $sale->items->firstOrFail()->getKey(),
            'quantity' => '1',
            'restock' => true,
        ]],
    ])->assertSessionHasNoErrors()->assertRedirect();
    $this->get(route('tenant.branches.pos.reports.index', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]))->assertOk();

    expect(InventoryBalance::query()->where('tenant_id', $context['tenant']->getKey())->value('quantity_on_hand'))
        ->toBe('9.000')
        ->and(PosSaleReturn::query()->where('tenant_id', $context['tenant']->getKey())->count())->toBe(1);

    $this->artisan('inventory:reconcile-balances', ['--tenant' => $context['tenant']->getKey()])
        ->expectsOutputToContain('Inventory balances match the movement ledger.')
        ->assertExitCode(0);
});

test('platform administrator who is also an outlet owner sees both active tenant and platform navigation', function () {
    $context = createPosCheckoutContext(['inventory.read']);
    PlatformAdministrator::query()->create(['user_id' => $context['user']->getKey()]);

    $this->get(route('tenant.branches.dashboard', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Dashboard')
        ->where('navigation.groups.0.title', 'Outlet')
        ->where('navigation.groups.1.title', 'Platform Admin')
        ->where('navigation.groups.1.items.0.title', 'Dashboard platform'));
});

test('platform administrator receives the platform-specific sidebar', function () {
    $administrator = User::factory()->create(['email_verified_at' => now()]);
    PlatformAdministrator::query()->create(['user_id' => $administrator->getKey()]);
    Auth::login($administrator);

    $this->get(route('platform.dashboard'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('platform/Dashboard')
            ->where('navigation.contextLabel', 'Platform Admin')
            ->has('navigation.groups.0.items', 6));
});

test('outlet manager can create a register only for an accessible outlet warehouse', function () {
    $context = createPosCheckoutContext();

    $this->post(route('tenant.branches.pos.registers.store', [
        'tenant' => $context['tenant']->slug,
        'branch' => $context['branch']->slug,
    ]), [
        'code' => 'KASIR-02',
        'name' => 'Kasir Cadangan',
        'warehouse_id' => $context['warehouse']->getKey(),
    ])->assertRedirect();

    expect(PosRegister::query()->where('tenant_id', $context['tenant']->getKey())->count())->toBe(2);
});

test('a tenant user cannot open a sale receipt under another tenant path', function () {
    $context = createPosCheckoutContext();
    $otherTenant = Tenant::factory()->create();
    $otherBranch = Branch::factory()->for($otherTenant)->create();

    $this->get(route('tenant.branches.pos.sales.show', [
        'tenant' => $otherTenant->slug,
        'branch' => $otherBranch->slug,
        'sale' => 1,
    ]))->assertNotFound();
});
