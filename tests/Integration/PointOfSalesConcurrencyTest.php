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
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Models\Modules\Inventory\Models\WarehouseUserAssignment;
use App\Models\Modules\Platform\Models\Plan;
use App\Models\Modules\PointOfSales\Models\PosRegister;
use App\Models\Modules\PointOfSales\Models\PosSale;
use App\Models\Modules\Subscription\Models\Subscription;
use App\Models\User;
use App\Modules\Inventory\Actions\PostStockDocument;
use App\Modules\Inventory\Enums\StockDocumentType;
use App\Modules\PointOfSales\Actions\CompleteSale;
use App\Modules\PointOfSales\Actions\OpenRegisterShift;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

test('concurrent checkouts for the final item create one sale and one stock movement', function () {
    if (! function_exists('pcntl_fork')) {
        $this->markTestSkipped('The approved MariaDB concurrency gate requires pcntl.');
    }

    $user = User::factory()->create(['email_verified_at' => now()]);
    $tenant = Tenant::factory()->create();
    $membership = TenantMembership::factory()->for($tenant)->for($user)->create();
    $branch = Branch::factory()->for($tenant)->create();
    $role = TenantRole::factory()->for($tenant)->branchScoped()->create();
    foreach (['pos.read', 'pos.shifts.open', 'pos.checkout'] as $code) {
        $permission = Permission::query()->where('code', $code)->firstOrFail();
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
    $tenantRole = TenantRole::factory()->for($tenant)->tenantScoped()->create();
    $stockPermission = Permission::query()->where('code', 'inventory.stocks.post')->firstOrFail();
    $tenantRole->permissions()->attach($stockPermission->getKey(), [
        'tenant_id' => $tenant->getKey(),
        'role_scope' => 'tenant',
    ]);
    TenantRoleAssignment::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'tenant_membership_id' => $membership->getKey(),
        'tenant_role_id' => $tenantRole->getKey(),
    ]);

    $context = app(TenantContext::class);
    $context->resolveTenant($tenant, $membership, $user);
    $context->resolveBranch($branch);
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
        'selling_price_idr' => 1000,
    ]);
    $register = PosRegister::query()->create([
        'tenant_id' => $tenant->getKey(),
        'branch_id' => $branch->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'code' => 'CONCURRENT-01',
        'name' => 'Concurrency register',
        'status' => 'active',
    ]);
    $plan = Plan::query()->create(['name' => 'Concurrency test', 'slug' => 'concurrency-test', 'status' => 'active']);
    $version = $plan->versions()->create([
        'version' => 1,
        'status' => 'published',
        'display_name' => 'Concurrency test',
        'description' => 'Integration test plan',
        'monthly_price_idr' => 100000,
        'yearly_price_idr' => 1000000,
        'module_codes' => ['inventory', 'point_of_sales'],
        'entitlements' => ['inventory.basic' => true, 'point_of_sales.checkout' => true],
        'limits' => [],
        'trial_days' => 0,
        'sort_order' => 0,
        'is_featured' => false,
        'cta_label' => 'Select',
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
    app(PostStockDocument::class)->handle(
        $tenant,
        $user,
        $warehouse,
        StockDocumentType::Opening,
        [['product_id' => $product->getKey(), 'quantity' => '1']],
        'opening-concurrent-pos-001',
    );
    app(OpenRegisterShift::class)->handle($tenant, $user, $register->getKey(), 0);
    $shiftId = (int) $register->shifts()->firstOrFail()->getKey();
    $tenantId = (int) $tenant->getKey();
    $membershipId = (int) $membership->getKey();
    $branchId = (int) $branch->getKey();
    $userId = (int) $user->getKey();
    $productId = (int) $product->getKey();
    $barrier = [];
    $children = [];

    for ($index = 0; $index < 2; $index++) {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        expect($pair)->not->toBeFalse();
        $pid = pcntl_fork();
        expect($pid)->toBeGreaterThanOrEqual(0);

        if ($pid === 0) {
            fclose($pair[0]);
            try {
                fread($pair[1], 1);
                DB::purge();
                $freshTenant = Tenant::query()->findOrFail($tenantId);
                $freshMembership = TenantMembership::query()->findOrFail($membershipId);
                $freshBranch = Branch::query()->findOrFail($branchId);
                $freshUser = User::query()->findOrFail($userId);
                $freshContext = app(TenantContext::class);
                $freshContext->resolveTenant($freshTenant, $freshMembership, $freshUser);
                $freshContext->resolveBranch($freshBranch);
                Auth::login($freshUser);
                app(CompleteSale::class)->handle($freshTenant, $freshUser, [
                    'shift_id' => $shiftId,
                    'idempotency_key' => 'concurrent-final-item-'.$index,
                    'items' => [['product_id' => $productId, 'quantity' => '1']],
                    'payment_method' => 'cash',
                    'cash_received_idr' => 1000,
                ]);
                fwrite($pair[1], "success\n");
                fclose($pair[1]);
                exit(0);
            } catch (ValidationException) {
                fwrite($pair[1], "rejected\n");
                fclose($pair[1]);
                exit(0);
            } catch (Throwable $exception) {
                fwrite($pair[1], 'error:'.get_class($exception).':'.$exception->getMessage()."\n");
                fclose($pair[1]);
                exit(1);
            }
        }

        fclose($pair[1]);
        $barrier[] = $pair[0];
        $children[] = $pid;
    }

    foreach ($barrier as $socket) {
        fwrite($socket, 'x');
    }
    $results = array_map(static fn ($socket): string => trim((string) stream_get_contents($socket)), $barrier);
    foreach ($barrier as $socket) {
        fclose($socket);
    }
    foreach ($children as $pid) {
        pcntl_waitpid($pid, $status);
        expect(pcntl_wifexited($status) && pcntl_wexitstatus($status) === 0)->toBeTrue();
    }

    expect(count(array_filter($results, static fn (string $result): bool => $result === 'success')))->toBe(1)
        ->and(count(array_filter($results, static fn (string $result): bool => $result === 'rejected')))->toBe(1)
        ->and(PosSale::query()->where('tenant_id', $tenantId)->count())->toBe(1)
        ->and(InventoryBalance::query()->where('tenant_id', $tenantId)->value('quantity_on_hand'))->toBe('0.000');
});
