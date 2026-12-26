<?php

namespace App\Http\Controllers\Modules\Inventory;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Core\Tenancy\Models\TenantMembership;
use App\Models\Modules\Inventory\Models\InventoryBalance;
use App\Models\Modules\Inventory\Models\InventoryMovement;
use App\Models\Modules\Inventory\Models\InventoryThreshold;
use App\Models\Modules\Inventory\Models\InventoryUnit;
use App\Models\Modules\Inventory\Models\OutletWarehouse;
use App\Models\Modules\Inventory\Models\Product;
use App\Models\Modules\Inventory\Models\ProductCategory;
use App\Models\Modules\Inventory\Models\WarehouseUserAssignment;
use App\Models\Modules\Subscription\Models\Subscription;
use App\Modules\Inventory\Services\InventoryQuantity;
use App\Modules\Inventory\Services\WarehouseAccess;
use App\Modules\Subscription\Services\EffectiveSubscriptionAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    public function index(Request $request, TenantContext $context, InventoryQuantity $quantities, WarehouseAccess $warehouseAccess): Response
    {
        Gate::authorize('tenant.permission', 'inventory.read');
        $tenant = $context->tenant();
        $branch = $context->branch();
        abort_if($branch === null, 404);
        $accessibleWarehouseIds = $warehouseAccess->idsForBranch($context, $branch);
        $mappings = OutletWarehouse::query()
            ->with('warehouse')
            ->where('tenant_id', $tenant->getKey())
            ->where('branch_id', $branch->getKey())
            ->whereIn('warehouse_id', $accessibleWarehouseIds)
            ->get();
        $warehouseIds = $mappings->pluck('warehouse_id')->all();
        $subscription = Subscription::query()->where('tenant_id', $tenant->getKey())->latest('id')->first();
        $search = trim((string) $request->query('search', ''));
        $filters = Validator::make($request->query(), [
            'warehouse_id' => ['nullable', 'integer'],
            'product_id' => ['nullable', 'integer'],
        ])->validate();
        $products = Product::query()
            ->with(['category:id,name', 'unit:id,name,code,decimal_places'])
            ->withSum(['balances as stock_quantity' => fn ($query) => $query->whereIn('warehouse_id', $warehouseIds)], 'quantity_on_hand')
            ->when($search !== '', fn ($query) => $query->where(fn ($nested) => $nested
                ->where('name', 'like', '%'.$search.'%')
                ->orWhere('sku', 'like', '%'.$search.'%')
                ->orWhere('barcode', 'like', '%'.$search.'%')))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Product $product): array => [
                'id' => $product->getKey(),
                'name' => $product->name,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'category' => $product->category?->name,
                'unit' => $product->unit->name,
                'unitCode' => $product->unit->code,
                'decimalPlaces' => $product->unit->decimal_places,
                'purchasePriceIdr' => $product->purchase_price_idr,
                'sellingPriceIdr' => $product->selling_price_idr,
                'taxRateBasisPoints' => $product->tax_rate_basis_points,
                'stockQuantity' => $product->stock_quantity ?? '0.000',
                'status' => $product->status,
            ]);
        $balanceRows = InventoryBalance::query()
            ->with(['product:id,name,sku', 'warehouse:id,name'])
            ->whereIn('warehouse_id', $warehouseIds)
            ->orderBy('product_id')
            ->limit(500)
            ->get();
        $thresholds = InventoryThreshold::query()
            ->whereIn('warehouse_id', $warehouseIds)
            ->whereIn('product_id', $balanceRows->pluck('product_id'))
            ->get()
            ->keyBy(fn (InventoryThreshold $threshold): string => $threshold->warehouse_id.':'.$threshold->product_id);
        $lowStock = $balanceRows->filter(function (InventoryBalance $balance) use ($thresholds, $quantities): bool {
            $threshold = $thresholds->get($balance->warehouse_id.':'.$balance->product_id);

            return $threshold !== null
            && $quantities->toMilliUnits($balance->quantity_on_hand, 3)
                <= $quantities->toMilliUnits($threshold->minimum_quantity, 3);
        })
            ->take(20)
            ->map(function (InventoryBalance $balance) use ($thresholds): array {
                $threshold = $thresholds->get($balance->warehouse_id.':'.$balance->product_id);

                return [
                    'product' => $balance->product->name,
                    'sku' => $balance->product->sku,
                    'warehouse' => $balance->warehouse->name,
                    'quantity' => $balance->quantity_on_hand,
                    'minimumQuantity' => $threshold?->minimum_quantity ?? '0.000',
                ];
            })->values();

        $movementQuery = InventoryMovement::query()
            ->with(['product:id,name,sku', 'warehouse:id,name', 'actor:id,name', 'document:id,reference,document_number'])
            ->whereIn('warehouse_id', $warehouseIds)
            ->when(isset($filters['warehouse_id']), fn ($query) => $query->where('warehouse_id', $filters['warehouse_id']))
            ->when(isset($filters['product_id']), fn ($query) => $query->where('product_id', $filters['product_id']))
            ->latest('posted_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();
        $movementBalances = InventoryBalance::query()
            ->whereIn('warehouse_id', $warehouseIds)
            ->when(isset($filters['warehouse_id']), fn ($query) => $query->where('warehouse_id', $filters['warehouse_id']))
            ->when(isset($filters['product_id']), fn ($query) => $query->where('product_id', $filters['product_id']))
            ->get()
            ->mapWithKeys(fn (InventoryBalance $balance): array => [
                $balance->warehouse_id.':'.$balance->product_id => $quantities->toMilliUnits($balance->quantity_on_hand, 3),
            ]);
        $recentMovements = $movementQuery->map(function (InventoryMovement $movement) use ($movementBalances, $quantities): array {
            $balanceKey = $movement->warehouse_id.':'.$movement->product_id;
            $balanceAfter = $movementBalances->get($balanceKey, 0);
            $quantity = $quantities->toMilliUnits($movement->quantity, 3);
            $movementBalances->put($balanceKey, $movement->direction === 'in' ? $balanceAfter - $quantity : $balanceAfter + $quantity);

            return [
                'id' => $movement->getKey(),
                'product' => $movement->product->name,
                'sku' => $movement->product->sku,
                'warehouse' => $movement->warehouse->name,
                'type' => $movement->movement_type,
                'direction' => $movement->direction,
                'quantity' => $movement->quantity,
                'balanceAfter' => $quantities->fromMilliUnits($balanceAfter),
                'reference' => $movement->document->reference ?? $movement->document->document_number,
                'actor' => $movement->actor->name,
                'postedAt' => $movement->posted_at->toIso8601String(),
            ];
        })->values();

        return Inertia::render('inventory/Index', [
            'tenant' => ['slug' => $tenant->slug, 'name' => $tenant->name],
            'branch' => ['slug' => $branch->slug, 'name' => $branch->name],
            'inventoryNavigation' => [
                'controls' => $context->allowsPermission('inventory.adjustments.submit')
                    || $context->allowsPermission('inventory.adjustments.approve')
                    || $context->allowsPermission('inventory.opnames.submit')
                    || $context->allowsPermission('inventory.opnames.approve'),
                'reports' => $context->allowsPermission('inventory.read'),
                'transfers' => $context->allowsPermission('inventory.transfers.manage')
                    && $subscription !== null
                    && app(EffectiveSubscriptionAccess::class)->hasFeature($subscription, 'inventory.transfers'),
                'multiOutletDashboard' => $context->allowsPermission('inventory.dashboard.multi_outlet')
                    && $subscription !== null
                    && app(EffectiveSubscriptionAccess::class)->hasFeature($subscription, 'inventory.multi_outlet_dashboard'),
            ],
            'search' => $search,
            'filters' => [
                'warehouseId' => isset($filters['warehouse_id']) ? (int) $filters['warehouse_id'] : null,
                'productId' => isset($filters['product_id']) ? (int) $filters['product_id'] : null,
            ],
            'products' => $products,
            'categories' => ProductCategory::query()->where('status', 'active')->orderBy('name')->get(['id', 'name', 'slug']),
            'allCategories' => ProductCategory::query()->orderBy('name')->get(['id', 'name', 'slug', 'status']),
            'units' => InventoryUnit::query()->where('status', 'active')->orderBy('name')->get(['id', 'code', 'name', 'decimal_places']),
            'allUnits' => InventoryUnit::query()->orderBy('name')->get(['id', 'code', 'name', 'decimal_places', 'status']),
            'warehouses' => $mappings->map(fn (OutletWarehouse $mapping): array => [
                'id' => $mapping->warehouse->getKey(),
                'code' => $mapping->warehouse->code,
                'name' => $mapping->warehouse->name,
                'isDefault' => $mapping->is_default,
                'status' => $mapping->warehouse->status,
            ])->values(),
            'branchMembers' => $context->allowsPermission('inventory.warehouses.manage')
                ? TenantMembership::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('status', 'active')
                    ->whereHas('branchRoleAssignments', fn ($query) => $query
                        ->where('branch_id', $branch->getKey())
                        ->where('role_scope', 'branch')
                        ->whereHas('role', fn ($roleQuery) => $roleQuery->where('scope', 'branch')->where('status', 'active')))
                    ->with('user:id,name')
                    ->get(['id', 'user_id'])
                    ->map(fn (TenantMembership $membership): array => ['id' => $membership->getKey(), 'name' => $membership->user->name])
                    ->values()
                : [],
            'warehouseAssignments' => $context->allowsPermission('inventory.warehouses.manage')
                ? WarehouseUserAssignment::query()
                    ->with('membership.user:id,name')
                    ->whereIn('warehouse_id', $mappings->pluck('warehouse_id'))
                    ->get()
                    ->map(fn (WarehouseUserAssignment $assignment): array => [
                        'warehouseId' => $assignment->warehouse_id,
                        'membershipId' => $assignment->tenant_membership_id,
                        'name' => $assignment->membership->user->name,
                    ])->values()
                : [],
            'lowStock' => $lowStock,
            'recentMovements' => $recentMovements,
            'csvPreview' => $request->session()->get('inventoryCsvPreview'),
        ]);
    }
}
