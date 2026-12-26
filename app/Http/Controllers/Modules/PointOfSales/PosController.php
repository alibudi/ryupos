<?php

namespace App\Http\Controllers\Modules\PointOfSales;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\PointOfSales\CompleteSaleRequest;
use App\Http\Requests\Modules\PointOfSales\OpenRegisterShiftRequest;
use App\Http\Requests\Modules\PointOfSales\StorePosRegisterRequest;
use App\Models\Modules\Inventory\Models\Product;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Models\Modules\PointOfSales\Models\PosRegister;
use App\Models\Modules\PointOfSales\Models\PosSale;
use App\Models\Modules\PointOfSales\Models\PosSaleItem;
use App\Models\Modules\PointOfSales\Models\PosSaleReturn;
use App\Models\Modules\PointOfSales\Models\PosShift;
use App\Models\User;
use App\Modules\Inventory\Services\InventoryQuantity;
use App\Modules\Inventory\Services\WarehouseAccess;
use App\Modules\PointOfSales\Actions\CompleteSale;
use App\Modules\PointOfSales\Actions\CreatePosRegister;
use App\Modules\PointOfSales\Actions\OpenRegisterShift;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PosController extends Controller
{
    public function index(Request $request, TenantContext $context, WarehouseAccess $warehouseAccess): Response
    {
        Gate::authorize('tenant.permission', 'pos.read');
        $branch = $context->branch();
        abort_if($branch === null, 404);
        $tenant = $context->tenant();
        $warehouseIds = $warehouseAccess->idsForBranch($context, $branch);
        $registers = PosRegister::query()
            ->with('warehouse:id,name')
            ->where('tenant_id', $tenant->getKey())
            ->where('branch_id', $branch->getKey())
            ->whereIn('warehouse_id', $warehouseIds)
            ->where('status', 'active')
            ->orderBy('name')
            ->get();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'register_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $selectedRegisterId = isset($filters['register_id']) ? (int) $filters['register_id'] : null;
        $selectedRegister = $registers->firstWhere('id', $selectedRegisterId) ?? $registers->first();
        $shift = PosShift::query()
            ->with('register:id,name,warehouse_id')
            ->where('tenant_id', $tenant->getKey())
            ->where('cashier_user_id', $request->user()->getKey())
            ->where('status', 'open')
            ->whereHas('register', fn ($query) => $query->where('branch_id', $branch->getKey()))
            ->first();
        if ($shift !== null) {
            $selectedRegister = $registers->firstWhere('id', $shift->register_id);
        }
        $products = collect();

        if ($selectedRegister !== null && $search !== '') {
            $products = Product::query()
                ->with('unit:id,name,decimal_places')
                ->withSum(['balances as stock_quantity' => fn ($query) => $query->where('warehouse_id', $selectedRegister->warehouse_id)], 'quantity_on_hand')
                ->where('tenant_id', $tenant->getKey())
                ->where('status', 'active')
                ->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('sku', 'like', '%'.$search.'%')
                        ->orWhere('barcode', 'like', '%'.$search.'%');
                })
                ->orderBy('name')
                ->limit(30)
                ->get()
                ->map(fn (Product $product): array => [
                    'id' => $product->getKey(),
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'barcode' => $product->barcode,
                    'unit' => $product->unit->name,
                    'decimalPlaces' => $product->unit->decimal_places,
                    'priceIdr' => $product->selling_price_idr,
                    'taxRateBasisPoints' => $product->tax_rate_basis_points,
                    'stockQuantity' => $product->stock_quantity ?? '0.000',
                ]);
        }

        return Inertia::render('pos/Terminal', [
            'tenant' => ['slug' => $tenant->slug, 'name' => $tenant->name],
            'branch' => ['slug' => $branch->slug, 'name' => $branch->name],
            'registers' => $registers->map(fn (PosRegister $register): array => [
                'id' => $register->getKey(),
                'name' => $register->name,
                'code' => $register->code,
                'warehouseName' => $register->warehouse->name,
            ])->values(),
            'warehouses' => Warehouse::query()->where('tenant_id', $tenant->getKey())
                ->whereIn('id', $warehouseIds)->where('status', 'active')->orderBy('name')
                ->get(['id', 'name'])->map(fn (Warehouse $warehouse): array => [
                    'id' => $warehouse->getKey(), 'name' => $warehouse->name,
                ])->values(),
            'selectedRegisterId' => $selectedRegister?->getKey(),
            'activeShift' => $shift === null ? null : [
                'id' => $shift->getKey(),
                'registerId' => $shift->register_id,
                'registerName' => $shift->register->name,
                'openingCashIdr' => $shift->opening_cash_idr,
            ],
            'products' => $products,
            'search' => $search,
            'canOpenShift' => Gate::allows('tenant.permission', 'pos.shifts.open'),
            'canManageRegisters' => Gate::allows('tenant.permission', 'pos.registers.manage'),
            'canCheckout' => Gate::allows('tenant.permission', 'pos.checkout'),
            'canApplyDiscount' => Gate::allows('tenant.permission', 'pos.discounts.apply'),
        ]);
    }

    public function openShift(OpenRegisterShiftRequest $request, TenantContext $context, OpenRegisterShift $action): RedirectResponse
    {
        $action->handle($context->tenant(), $request->user(), (int) $request->validated('register_id'), (int) $request->validated('opening_cash_idr'));

        return back()->with('success', 'Shift kasir berhasil dibuka.');
    }

    public function storeRegister(StorePosRegisterRequest $request, TenantContext $context, CreatePosRegister $action): RedirectResponse
    {
        $action->handle($context->tenant(), $request->user(), [
            'code' => $request->validated('code'),
            'name' => $request->validated('name'),
            'warehouse_id' => (int) $request->validated('warehouse_id'),
        ]);

        return back()->with('success', 'Register POS berhasil dibuat.');
    }

    public function checkout(CompleteSaleRequest $request, TenantContext $context, CompleteSale $action): RedirectResponse
    {
        $sale = $action->handle($context->tenant(), $request->user(), $request->saleData());

        return to_route('tenant.branches.pos.sales.show', [
            'tenant' => $context->tenant()->slug,
            'branch' => $context->branch()->slug,
            'sale' => $sale->getKey(),
        ]);
    }

    public function sales(Request $request, TenantContext $context): Response
    {
        Gate::authorize('tenant.permission', 'pos.read');
        $branch = $context->branch();
        abort_if($branch === null, 404);
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'cashier_id' => ['nullable', 'integer'],
        ]);
        $sales = PosSale::query()->with([
            'cashier:id,name', 'register:id,name', 'items.returns', 'payments', 'returns.actor:id,name', 'returns.items',
        ])
            ->where('tenant_id', $context->tenantId())
            ->where('branch_id', $branch->getKey())
            ->when($filters['from'] ?? null, fn ($query, string $date) => $query->whereDate('sold_at', '>=', $date))
            ->when($filters['to'] ?? null, fn ($query, string $date) => $query->whereDate('sold_at', '<=', $date))
            ->when($filters['cashier_id'] ?? null, fn ($query, int $cashierId) => $query->where('cashier_user_id', $cashierId))
            ->latest('sold_at')->paginate(25)->withQueryString()
            ->through(fn (PosSale $sale): array => $this->saleSummary($sale));
        $cashiers = User::query()->whereIn('id', PosSale::query()
            ->where('tenant_id', $context->tenantId())
            ->where('branch_id', $branch->getKey())
            ->select('cashier_user_id')->distinct())
            ->orderBy('name')->get(['id', 'name'])
            ->map(fn (User $cashier): array => ['id' => $cashier->getKey(), 'name' => $cashier->name])->values();

        return Inertia::render('pos/Sales/Index', [
            'tenant' => ['slug' => $context->tenant()->slug],
            'branch' => ['slug' => $branch->slug],
            'sales' => $sales,
            'filters' => $filters,
            'cashiers' => $cashiers,
        ]);
    }

    public function show(Request $request, TenantContext $context): Response
    {
        Gate::authorize('tenant.permission', 'pos.read');
        $branch = $context->branch();
        abort_if($branch === null, 404);
        $sale = PosSale::query()->with([
            'cashier:id,name', 'register:id,name', 'items.product.unit', 'items.returns', 'payments',
            'returns.actor:id,name', 'returns.items',
        ])
            ->where('tenant_id', $context->tenantId())
            ->where('branch_id', $branch->getKey())
            ->whereKey((int) $request->route('sale'))
            ->firstOrFail();

        return Inertia::render('pos/Sales/Receipt', [
            'tenant' => ['slug' => $context->tenant()->slug],
            'branch' => ['slug' => $branch->slug],
            'sale' => $this->saleSummary($sale),
            'canManageReturns' => Gate::allows('tenant.permission', 'pos.returns.manage'),
            'canRestockReturns' => Gate::allows('tenant.permission', 'inventory.stocks.post'),
        ]);
    }

    /** @return array<string, mixed> */
    private function saleSummary(PosSale $sale): array
    {
        $quantityService = app(InventoryQuantity::class);

        return [
            'id' => $sale->getKey(),
            'saleNumber' => $sale->sale_number,
            'soldAt' => Carbon::parse($sale->sold_at)->toIso8601String(),
            'cashier' => $sale->cashier->name,
            'register' => $sale->register->name,
            'subtotalIdr' => $sale->subtotal_idr,
            'discountIdr' => $sale->discount_idr,
            'taxIdr' => $sale->tax_idr,
            'totalIdr' => $sale->total_idr,
            'items' => $sale->items->map(function (PosSaleItem $item) use ($quantityService): array {
                $soldMilliUnits = $quantityService->toMilliUnits((string) $item->quantity, 3);
                $returnedMilliUnits = $item->returns->sum(
                    fn ($returnedItem): int => $quantityService->toMilliUnits((string) $returnedItem->quantity, 3),
                );

                return [
                    'id' => $item->getKey(),
                    'name' => $item->product_name_snapshot,
                    'sku' => $item->sku_snapshot,
                    'quantity' => $item->quantity,
                    'returnedQuantity' => $quantityService->fromMilliUnits($returnedMilliUnits),
                    'remainingQuantity' => $quantityService->fromMilliUnits(max(0, $soldMilliUnits - $returnedMilliUnits)),
                    'unitPriceIdr' => $item->unit_price_idr,
                    'discountIdr' => $item->discount_idr,
                    'taxIdr' => $item->tax_idr,
                    'taxRateBasisPoints' => $item->tax_rate_basis_points,
                    'lineTotalIdr' => $item->line_total_idr,
                ];
            })->values(),
            'returns' => $sale->returns->map(fn (PosSaleReturn $saleReturn): array => [
                'returnNumber' => $saleReturn->return_number,
                'reason' => $saleReturn->reason,
                'actor' => $saleReturn->actor->name,
                'returnedAt' => Carbon::parse($saleReturn->returned_at)->toIso8601String(),
                'refundMethod' => $saleReturn->refund_method,
                'refundAmountIdr' => $saleReturn->refund_amount_idr,
                'refundReference' => $saleReturn->refund_reference,
                'items' => $saleReturn->items->map(fn ($item): array => [
                    'saleItemId' => $item->sale_item_id,
                    'quantity' => $item->quantity,
                    'restocked' => $item->restocked,
                    'refundAmountIdr' => $item->refund_amount_idr,
                ])->values(),
            ])->values(),
            'payments' => $sale->payments->map(fn ($payment): array => [
                'method' => $payment->method,
                'amountIdr' => $payment->amount_idr,
                'cashReceivedIdr' => $payment->cash_received_idr,
                'changeIdr' => $payment->change_idr,
                'reference' => $payment->reference,
            ])->values(),
        ];
    }
}
