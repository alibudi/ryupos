<?php

namespace App\Http\Controllers\Modules\Inventory;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Modules\Inventory\Models\InventoryBalance;
use App\Models\Modules\Inventory\Models\InventoryMovement;
use App\Models\Modules\Inventory\Models\ProductCategory;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\InventoryValuation;
use App\Modules\Inventory\Services\WarehouseAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryReportController extends Controller
{
    public function index(Request $request, TenantContext $context, WarehouseAccess $warehouseAccess, InventoryValuation $valuation): Response
    {
        Gate::authorize('tenant.permission', 'inventory.read');
        $branch = $context->branch();
        abort_if($branch === null, 404);
        $warehouseIds = $warehouseAccess->idsForBranch($context, $branch);
        $filters = Validator::make($request->query(), [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'warehouse_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'integer'],
        ])->validate();
        if (isset($filters['warehouse_id']) && ! in_array((int) $filters['warehouse_id'], $warehouseIds, true)) {
            abort(404);
        }

        $movements = $this->movementQuery($warehouseIds, $filters)
            ->latest('posted_at')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (InventoryMovement $movement): array => $this->movementRow($movement));
        $balances = InventoryBalance::query()
            ->with(['warehouse:id,name', 'product:id,name,sku,purchase_price_idr'])
            ->whereIn('warehouse_id', $warehouseIds)
            ->when(isset($filters['warehouse_id']), fn ($query) => $query->where('warehouse_id', $filters['warehouse_id']))
            ->when(isset($filters['category_id']), fn ($query) => $query->whereHas('product', fn ($productQuery) => $productQuery->where('product_category_id', $filters['category_id'])))
            ->orderBy('warehouse_id')
            ->orderBy('product_id')
            ->limit(1000)
            ->get()
            ->map(fn (InventoryBalance $balance): array => [
                'warehouse' => $balance->warehouse->name,
                'product' => $balance->product->name,
                'sku' => $balance->product->sku,
                'quantity' => $balance->quantity_on_hand,
                'indicativeValueIdr' => $valuation->indicativeValueIdr($balance->quantity_on_hand, $balance->product->purchase_price_idr),
            ]);

        return Inertia::render('inventory/Reports/Index', [
            'tenant' => ['slug' => $context->tenant()->slug],
            'branch' => ['slug' => $branch->slug],
            'warehouses' => Warehouse::query()->whereIn('id', $warehouseIds)->orderBy('name')->get(['id', 'name']),
            'categories' => ProductCategory::query()->orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
            'canExport' => $context->allowsPermission('inventory.reports.export'),
            'balances' => $balances,
            'movements' => $movements,
        ]);
    }

    public function export(Request $request, TenantContext $context, WarehouseAccess $warehouseAccess): StreamedResponse
    {
        Gate::authorize('tenant.permission', 'inventory.reports.export');
        $branch = $context->branch();
        abort_if($branch === null, 404);
        $warehouseIds = $warehouseAccess->idsForBranch($context, $branch);
        $filters = Validator::make($request->query(), [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'warehouse_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'integer'],
        ])->validate();
        if (isset($filters['warehouse_id']) && ! in_array((int) $filters['warehouse_id'], $warehouseIds, true)) {
            abort(404);
        }

        return response()->streamDownload(function () use ($warehouseIds, $filters): void {
            $output = fopen('php://output', 'wb');
            fputcsv($output, ['Waktu', 'Gudang', 'SKU', 'Produk', 'Tipe', 'Arah', 'Jumlah', 'Referensi', 'Pengguna']);
            foreach ($this->movementQuery($warehouseIds, $filters)->orderBy('posted_at')->orderBy('id')->cursor() as $movement) {
                fputcsv($output, [
                    $movement->posted_at->toDateTimeString(),
                    $this->safeCsvCell($movement->warehouse->name),
                    $this->safeCsvCell($movement->product->sku),
                    $this->safeCsvCell($movement->product->name),
                    $this->safeCsvCell($movement->movement_type),
                    $this->safeCsvCell($movement->direction),
                    $movement->quantity,
                    $this->safeCsvCell($movement->document->reference ?? $movement->document->document_number),
                    $this->safeCsvCell($movement->actor->name),
                ]);
            }
            fclose($output);
        }, 'inventory-movements.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportBalances(Request $request, TenantContext $context, WarehouseAccess $warehouseAccess, InventoryValuation $valuation): StreamedResponse
    {
        Gate::authorize('tenant.permission', 'inventory.reports.export');
        $branch = $context->branch();
        abort_if($branch === null, 404);
        $warehouseIds = $warehouseAccess->idsForBranch($context, $branch);
        $filters = Validator::make($request->query(), [
            'warehouse_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'integer'],
        ])->validate();
        if (isset($filters['warehouse_id']) && ! in_array((int) $filters['warehouse_id'], $warehouseIds, true)) {
            abort(404);
        }

        return response()->streamDownload(function () use ($warehouseIds, $filters, $valuation): void {
            $output = fopen('php://output', 'wb');
            fputcsv($output, ['Gudang', 'SKU', 'Produk', 'Saldo', 'Nilai indikatif IDR']);
            InventoryBalance::query()
                ->with(['warehouse:id,name', 'product:id,name,sku,purchase_price_idr'])
                ->whereIn('warehouse_id', $warehouseIds)
                ->when(isset($filters['warehouse_id']), fn ($query) => $query->where('warehouse_id', $filters['warehouse_id']))
                ->when(isset($filters['category_id']), fn ($query) => $query->whereHas('product', fn ($productQuery) => $productQuery->where('product_category_id', $filters['category_id'])))
                ->orderBy('warehouse_id')
                ->orderBy('product_id')
                ->cursor()
                ->each(function (InventoryBalance $balance) use ($output, $valuation): void {
                    fputcsv($output, [
                        $this->safeCsvCell($balance->warehouse->name),
                        $this->safeCsvCell($balance->product->sku),
                        $this->safeCsvCell($balance->product->name),
                        $balance->quantity_on_hand,
                        $valuation->indicativeValueIdr($balance->quantity_on_hand, $balance->product->purchase_price_idr),
                    ]);
                });
            fclose($output);
        }, 'inventory-balances.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @param array<int, int> $warehouseIds
     * @param  array{from?: string, to?: string, warehouse_id?: int|string, category_id?: int|string}  $filters
     */
    private function movementQuery(array $warehouseIds, array $filters): Builder
    {
        return InventoryMovement::query()
            ->with(['product:id,name,sku,product_category_id', 'warehouse:id,name', 'actor:id,name', 'document:id,reference,document_number'])
            ->whereIn('warehouse_id', $warehouseIds)
            ->when(isset($filters['warehouse_id']), fn ($query) => $query->where('warehouse_id', $filters['warehouse_id']))
            ->when(isset($filters['category_id']), fn ($query) => $query->whereHas('product', fn ($productQuery) => $productQuery->where('product_category_id', $filters['category_id'])))
            ->when(isset($filters['from']), fn ($query) => $query->whereDate('posted_at', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($query) => $query->whereDate('posted_at', '<=', $filters['to']));
    }

    /** @return array<string, int|string> */
    private function movementRow(InventoryMovement $movement): array
    {
        return [
            'id' => $movement->getKey(),
            'postedAt' => $movement->posted_at->toDateTimeString(),
            'warehouse' => $movement->warehouse->name,
            'product' => $movement->product->name,
            'sku' => $movement->product->sku,
            'type' => $movement->movement_type,
            'direction' => $movement->direction,
            'quantity' => $movement->quantity,
            'reference' => $movement->document->reference ?? $movement->document->document_number,
            'actor' => $movement->actor->name,
        ];
    }

    private function safeCsvCell(string $value): string
    {
        return preg_match('/^[=+@\-\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
