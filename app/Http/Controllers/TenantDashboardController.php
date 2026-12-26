<?php

namespace App\Http\Controllers;

use App\Core\Tenancy\TenantContext;
use App\Models\Modules\Inventory\Models\InventoryBalance;
use App\Models\Modules\Inventory\Models\InventoryMovement;
use App\Models\Modules\Inventory\Models\Product;
use App\Models\Modules\PointOfSales\Models\PosRegister;
use App\Models\Modules\PointOfSales\Models\PosSale;
use App\Models\Modules\PointOfSales\Models\PosShift;
use App\Models\Modules\Subscription\Models\Subscription;
use App\Modules\Inventory\Services\WarehouseAccess;
use App\Modules\Subscription\Services\EffectiveSubscriptionAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TenantDashboardController extends Controller
{
    public function show(
        Request $request,
        TenantContext $context,
        WarehouseAccess $warehouseAccess,
        EffectiveSubscriptionAccess $subscriptionAccess,
    ): Response {
        Gate::authorize('tenant.permission', 'dashboard.read');

        $tenant = $context->tenant();
        $branch = $context->branch();
        abort_if($branch === null, 404);
        $subscription = Subscription::query()->where('tenant_id', $tenant->getKey())->latest('id')->first();

        $inventory = null;
        if ($context->allowsPermission('inventory.read') && $subscription !== null
            && $subscriptionAccess->hasFeature($subscription, 'inventory.basic')) {
            $warehouseIds = $warehouseAccess->idsForBranch($context, $branch);
            $balances = InventoryBalance::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereIn('warehouse_id', $warehouseIds);

            $inventory = [
                'productCount' => Product::query()->where('tenant_id', $tenant->getKey())->where('status', 'active')->count(),
                'warehouseCount' => count($warehouseIds),
                'stockLineCount' => (clone $balances)->count(),
                'totalUnits' => (string) (clone $balances)->sum('quantity_on_hand'),
                'movementsToday' => InventoryMovement::query()->whereIn('warehouse_id', $warehouseIds)
                    ->whereDate('posted_at', today())->count(),
            ];
        }

        $pos = null;
        if ($context->allowsPermission('pos.read') && $subscription !== null
            && $subscriptionAccess->hasFeature($subscription, 'point_of_sales.checkout')) {
            $salesToday = PosSale::query()->where('tenant_id', $tenant->getKey())
                ->where('branch_id', $branch->getKey())->whereDate('sold_at', today());
            $pos = [
                'salesTodayCount' => (clone $salesToday)->count(),
                'salesTodayIdr' => (int) (clone $salesToday)->sum('total_idr'),
                'openShiftCount' => PosShift::query()->where('tenant_id', $tenant->getKey())
                    ->where('status', 'open')
                    ->whereIn('register_id', PosRegister::query()->where('tenant_id', $tenant->getKey())
                        ->where('branch_id', $branch->getKey())->select('id'))
                    ->count(),
            ];
        }

        $billing = null;
        if ($context->allowsPermission('subscription.billing.manage') && $subscription !== null) {
            $billing = [
                'status' => $subscriptionAccess->effectiveStatus($subscription)->value,
                'planName' => $subscriptionAccess->effectiveSnapshot($subscription)['plan_name'] ?? 'Paket aktif',
                'periodEndsAt' => $subscriptionAccess->effectivePeriodEndsAt($subscription)?->toDateString(),
            ];
        }

        return Inertia::render('Dashboard', [
            'tenantContext' => [
                'tenant' => ['slug' => $tenant->slug, 'name' => $tenant->name],
                'branch' => ['slug' => $branch->slug, 'name' => $branch->name],
            ],
            'overview' => [
                'name' => $request->user()->name,
                'role' => $context->tenantRoleAssignments()->pluck('role.name')
                    ->merge($context->branchRoleAssignments()->pluck('role.name'))->unique()->implode(' · '),
                'inventory' => $inventory,
                'pos' => $pos,
                'billing' => $billing,
            ],
        ]);
    }
}
