<?php

namespace App\Http\Controllers\Modules\Inventory;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Modules\Inventory\Models\InventoryBalance;
use App\Models\Modules\Inventory\Models\OutletWarehouse;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Models\Modules\Inventory\Models\WarehouseUserAssignment;
use App\Models\Modules\Subscription\Models\Subscription;
use App\Modules\Subscription\Services\EffectiveSubscriptionAccess;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InventoryDashboardController extends Controller
{
    public function tenant(
        TenantContext $context,
        EffectiveSubscriptionAccess $subscriptionAccess,
    ): Response {
        Gate::authorize('tenant.permission', 'inventory.dashboard.multi_outlet');
        $tenant = $context->tenant();
        $subscription = Subscription::query()->where('tenant_id', $tenant->getKey())->latest('id')->first();
        abort_unless($subscription !== null && $subscriptionAccess->hasFeature($subscription, 'inventory.multi_outlet_dashboard'), 403);

        $warehouseQuery = Warehouse::query()->where('tenant_id', $tenant->getKey())->where('status', 'active');
        if (! $context->allowsPermission('inventory.warehouses.manage')) {
            $assignedWarehouseIds = WarehouseUserAssignment::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('tenant_membership_id', $context->membership()->getKey())
                ->pluck('warehouse_id');
            $warehouseQuery->whereIn('id', $assignedWarehouseIds);
        }

        $warehouses = $warehouseQuery->orderBy('name')->get(['id', 'name', 'code']);
        $warehouseIds = $warehouses->modelKeys();
        $mappings = OutletWarehouse::query()
            ->with('branch:id,name,slug')
            ->where('tenant_id', $tenant->getKey())
            ->whereIn('warehouse_id', $warehouseIds)
            ->get()
            ->groupBy('warehouse_id');
        $balances = InventoryBalance::query()
            ->with(['product:id,name,sku', 'warehouse:id,name'])
            ->whereIn('warehouse_id', $warehouseIds)
            ->orderBy('warehouse_id')
            ->orderBy('product_id')
            ->limit(2000)
            ->get()
            ->flatMap(function (InventoryBalance $balance) use ($mappings): array {
                $outlets = $mappings->get($balance->warehouse_id, collect());
                $outlets = $outlets->isEmpty() ? collect([null]) : $outlets;

                return $outlets->map(fn (?OutletWarehouse $mapping): array => [
                    'outlet' => $mapping?->branch?->name ?? 'Belum ditautkan ke outlet',
                    'warehouse' => $balance->warehouse->name,
                    'product' => $balance->product->name,
                    'sku' => $balance->product->sku,
                    'quantity' => $balance->quantity_on_hand,
                ])->all();
            })
            ->values();
        $outletSummary = $balances->groupBy('outlet')->map(fn ($rows, string $outlet): array => [
            'outlet' => $outlet,
            'warehouseCount' => $rows->pluck('warehouse')->unique()->count(),
            'productLines' => $rows->count(),
        ])->values();

        return Inertia::render('inventory/Dashboard/Tenant', [
            'tenant' => ['name' => $tenant->name, 'slug' => $tenant->slug],
            'outletSummary' => $outletSummary,
            'balances' => $balances,
        ]);
    }
}
