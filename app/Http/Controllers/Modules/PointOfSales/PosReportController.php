<?php

namespace App\Http\Controllers\Modules\PointOfSales;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Modules\PointOfSales\Models\PosCashMovement;
use App\Models\Modules\PointOfSales\Models\PosRegister;
use App\Models\Modules\PointOfSales\Models\PosSale;
use App\Models\Modules\PointOfSales\Models\PosSaleItem;
use App\Models\Modules\PointOfSales\Models\PosSalePayment;
use App\Models\Modules\PointOfSales\Models\PosSaleReturn;
use App\Models\Modules\PointOfSales\Models\PosSaleReturnItem;
use App\Models\Modules\PointOfSales\Models\PosShift;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PosReportController extends Controller
{
    public function index(Request $request, TenantContext $context): Response
    {
        Gate::authorize('tenant.permission', 'pos.reports.read');
        $branch = $context->branch();
        abort_if($branch === null, 404);
        $filters = $this->validatedFilters($request);
        $sales = $this->salesQuery($context, $filters);
        $returns = $this->returnsQuery($context, $filters);
        $returnItems = $this->returnItemsQuery($context, $filters);
        $cashMovements = $this->cashMovementsQuery($context, $filters);

        $grossSalesIdr = (int) (clone $sales)->sum('subtotal_idr');
        $discountIdr = (int) (clone $sales)->sum('discount_idr');
        $taxIdr = (int) (clone $sales)->sum('tax_idr');
        $refundSubtotalIdr = (int) (clone $returnItems)->sum('subtotal_idr');
        $refundDiscountIdr = (int) (clone $returnItems)->sum('discount_idr');
        $refundTaxIdr = (int) (clone $returnItems)->sum('tax_idr');
        $refundsIdr = (int) (clone $returns)->sum('refund_amount_idr');
        $netSalesIdr = $grossSalesIdr - $discountIdr - ($refundSubtotalIdr - $refundDiscountIdr);

        $salesByMethod = PosSalePayment::query()
            ->where('tenant_id', $context->tenantId())
            ->whereHas('sale', fn (Builder $query) => $this->applySaleScope($query, $context, $filters))
            ->select('method')
            ->selectRaw('SUM(amount_idr) as amount_idr')
            ->groupBy('method')->get()->keyBy('method');
        $refundsByMethod = (clone $returns)->select('refund_method')
            ->selectRaw('SUM(refund_amount_idr) as amount_idr')->groupBy('refund_method')->get()->keyBy('refund_method');
        $paymentMethods = $salesByMethod->keys()->merge($refundsByMethod->keys())->unique()->sort()->values()
            ->map(fn (string $method): array => [
                'method' => $method,
                'salesAmountIdr' => (int) ($salesByMethod->get($method)?->amount_idr ?? 0),
                'refundAmountIdr' => (int) ($refundsByMethod->get($method)?->amount_idr ?? 0),
            ])->values();

        $soldProducts = PosSaleItem::query()
            ->where('tenant_id', $context->tenantId())
            ->whereHas('sale', fn (Builder $query) => $this->applySaleScope($query, $context, $filters))
            ->select('product_id')
            ->selectRaw('MIN(product_name_snapshot) as product_name_snapshot')
            ->selectRaw('SUM(quantity) as quantity')
            ->selectRaw('SUM(line_total_idr) as total_idr')
            ->groupBy('product_id')->get()->keyBy('product_id');
        $returnedProducts = (clone $returnItems)->select('product_id')
            ->selectRaw('SUM(quantity) as quantity')
            ->selectRaw('SUM(refund_amount_idr) as refund_idr')
            ->groupBy('product_id')->get()->keyBy('product_id');
        $productSales = $soldProducts->map(fn ($row, int|string $productId): array => [
            'productId' => (int) $productId,
            'name' => $row->product_name_snapshot,
            'soldQuantity' => $row->quantity,
            'returnedQuantity' => $returnedProducts->get($productId)?->quantity ?? '0.000',
            'salesIdr' => (int) $row->total_idr,
            'refundIdr' => (int) ($returnedProducts->get($productId)?->refund_idr ?? 0),
        ])->sortByDesc('salesIdr')->values();

        $cashTotals = (clone $cashMovements)->select('kind')
            ->selectRaw('SUM(amount_idr) as amount_idr')->groupBy('kind')->get()->keyBy('kind');
        $shifts = PosShift::query()->with(['register:id,name', 'cashier:id,name', 'closedBy:id,name'])
            ->where('tenant_id', $context->tenantId())
            ->whereHas('register', fn (Builder $query) => $query->where('branch_id', $branch->getKey()))
            ->when($filters['register_id'] ?? null, fn (Builder $query, int $registerId) => $query->where('register_id', $registerId))
            ->when($filters['from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('closed_at', '>=', $date))
            ->when($filters['to'] ?? null, fn (Builder $query, string $date) => $query->whereDate('closed_at', '<=', $date))
            ->where('status', 'closed')->latest('closed_at')->limit(100)->get()
            ->map(fn (PosShift $shift): array => [
                'id' => $shift->getKey(),
                'register' => $shift->register->name,
                'cashier' => $shift->cashier->name,
                'closedBy' => $shift->closedBy?->name,
                'closedAt' => $shift->closed_at?->toIso8601String(),
                'expectedCashIdr' => $shift->expected_closing_cash_idr,
                'countedCashIdr' => $shift->counted_closing_cash_idr,
                'varianceIdr' => $shift->closing_variance_idr,
            ])->values();

        return Inertia::render('pos/Reports/Index', [
            'tenant' => ['slug' => $context->tenant()->slug],
            'branch' => ['slug' => $branch->slug],
            'filters' => $filters,
            'summary' => [
                'salesCount' => (clone $sales)->count(),
                'returnsCount' => (clone $returns)->count(),
                'grossSalesIdr' => $grossSalesIdr,
                'discountIdr' => $discountIdr,
                'returnsBeforeTaxIdr' => $refundSubtotalIdr - $refundDiscountIdr,
                'netSalesIdr' => $netSalesIdr,
                'taxCollectedIdr' => $taxIdr - $refundTaxIdr,
                'refundsIdr' => $refundsIdr,
                'netCollectedIdr' => $netSalesIdr + $taxIdr - $refundTaxIdr,
                'cashInIdr' => (int) ($cashTotals->get('cash_in')?->amount_idr ?? 0),
                'cashOutIdr' => (int) ($cashTotals->get('cash_out')?->amount_idr ?? 0),
                'cashRefundIdr' => (int) ($cashTotals->get('refund')?->amount_idr ?? 0),
            ],
            'paymentMethods' => $paymentMethods,
            'products' => $productSales,
            'shifts' => $shifts,
            'registers' => PosRegister::query()
                ->where('tenant_id', $context->tenantId())->where('branch_id', $branch->getKey())
                ->orderBy('name')->get(['id', 'name'])->map(fn ($register): array => [
                    'id' => $register->getKey(), 'name' => $register->name,
                ])->values(),
        ]);
    }

    public function export(Request $request, TenantContext $context): StreamedResponse
    {
        Gate::authorize('tenant.permission', 'pos.reports.read');
        abort_if($context->branch() === null, 404);
        $filters = $this->validatedFilters($request);

        return response()->streamDownload(function () use ($context, $filters): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                return;
            }
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['Tanggal', 'Jenis', 'Referensi', 'Register', 'Kasir/Actor', 'Metode', 'Gross IDR', 'Diskon IDR', 'Retur IDR', 'Pajak IDR', 'Net Sales IDR', 'Kas Masuk IDR', 'Kas Keluar IDR', 'Kas Expected IDR', 'Kas Aktual IDR', 'Selisih IDR'], ',', '"', '');

            $this->salesQuery($context, $filters)->with(['register:id,name', 'cashier:id,name', 'payments'])->chunkById(300, function ($sales) use ($stream): void {
                foreach ($sales as $sale) {
                    fputcsv($stream, $this->safeCsvRow([
                        $sale->sold_at->toIso8601String(), 'sale', $sale->sale_number,
                        $sale->register->name, $sale->cashier->name, $sale->payments->first()?->method,
                        $sale->subtotal_idr, $sale->discount_idr, 0, $sale->tax_idr,
                        $sale->subtotal_idr - $sale->discount_idr,
                        0, 0, 0, 0, 0,
                    ]), ',', '"', '');
                }
            });

            $this->returnsQuery($context, $filters)->with(['sale.register:id,name', 'actor:id,name', 'items'])->chunkById(300, function ($returns) use ($stream): void {
                foreach ($returns as $saleReturn) {
                    $subtotal = $saleReturn->items->sum('subtotal_idr');
                    $discount = $saleReturn->items->sum('discount_idr');
                    $tax = $saleReturn->items->sum('tax_idr');
                    fputcsv($stream, $this->safeCsvRow([
                        $saleReturn->returned_at->toIso8601String(), 'return', $saleReturn->return_number,
                        $saleReturn->sale->register->name, $saleReturn->actor->name, $saleReturn->refund_method,
                        0, 0, $subtotal - $discount, -$tax, -($subtotal - $discount),
                        0, $saleReturn->refund_method === 'cash' ? $saleReturn->refund_amount_idr : 0,
                        0, 0, 0,
                    ]), ',', '"', '');
                }
            });

            $this->cashMovementsQuery($context, $filters)->with(['shift.register:id,name', 'actor:id,name'])->chunkById(300, function ($movements) use ($stream): void {
                foreach ($movements as $movement) {
                    fputcsv($stream, $this->safeCsvRow([
                        $movement->recorded_at->toIso8601String(), $movement->kind, 'CASH-'.$movement->getKey(),
                        $movement->shift->register->name, $movement->actor->name, null,
                        0, 0, 0, 0, 0,
                        $movement->kind === 'cash_in' ? $movement->amount_idr : 0,
                        in_array($movement->kind, ['cash_out', 'refund'], true) ? $movement->amount_idr : 0,
                        0, 0, 0,
                    ]), ',', '"', '');
                }
            });

            PosShift::query()->with(['register:id,name', 'cashier:id,name'])
                ->where('tenant_id', $context->tenantId())
                ->whereHas('register', fn (Builder $query) => $query->where('branch_id', $context->branch()?->getKey()))
                ->when($filters['register_id'] ?? null, fn (Builder $query, int $registerId) => $query->where('register_id', $registerId))
                ->when($filters['from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('closed_at', '>=', $date))
                ->when($filters['to'] ?? null, fn (Builder $query, string $date) => $query->whereDate('closed_at', '<=', $date))
                ->where('status', 'closed')->chunkById(300, function ($shifts) use ($stream): void {
                    foreach ($shifts as $shift) {
                        fputcsv($stream, $this->safeCsvRow([
                            $shift->closed_at->toIso8601String(), 'shift_close', 'SHIFT-'.$shift->getKey(),
                            $shift->register->name, $shift->cashier->name, null,
                            0, 0, 0, 0, 0, 0, 0,
                            $shift->expected_closing_cash_idr, $shift->counted_closing_cash_idr, $shift->closing_variance_idr,
                        ]), ',', '"', '');
                    }
                });

            fclose($stream);
        }, 'pos-report.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{from?: string, to?: string, register_id?: int} */
    private function validatedFilters(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'register_id' => ['nullable', 'integer', 'min:1'],
        ]);
        if (isset($data['register_id'])) {
            $data['register_id'] = (int) $data['register_id'];
        }

        return $data;
    }

    /** @param array{from?: string, to?: string, register_id?: int} $filters */
    private function salesQuery(TenantContext $context, array $filters): Builder
    {
        return $this->applySaleScope(PosSale::query(), $context, $filters);
    }

    /** @param array{from?: string, to?: string, register_id?: int} $filters */
    private function applySaleScope(Builder $query, TenantContext $context, array $filters): Builder
    {
        return $query->where('tenant_id', $context->tenantId())
            ->where('branch_id', $context->branch()?->getKey())
            ->when($filters['from'] ?? null, fn (Builder $builder, string $date) => $builder->whereDate('sold_at', '>=', $date))
            ->when($filters['to'] ?? null, fn (Builder $builder, string $date) => $builder->whereDate('sold_at', '<=', $date))
            ->when($filters['register_id'] ?? null, fn (Builder $builder, int $registerId) => $builder->where('register_id', $registerId));
    }

    /** @param array{from?: string, to?: string, register_id?: int} $filters */
    private function returnsQuery(TenantContext $context, array $filters): Builder
    {
        return PosSaleReturn::query()->where('tenant_id', $context->tenantId())
            ->whereHas('sale', fn (Builder $query) => $this->applySaleScope($query, $context, []))
            ->when($filters['from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('returned_at', '>=', $date))
            ->when($filters['to'] ?? null, fn (Builder $query, string $date) => $query->whereDate('returned_at', '<=', $date))
            ->when($filters['register_id'] ?? null, fn (Builder $query, int $registerId) => $query->whereHas('sale', fn (Builder $saleQuery) => $saleQuery->where('register_id', $registerId)));
    }

    /** @param array{from?: string, to?: string, register_id?: int} $filters */
    private function returnItemsQuery(TenantContext $context, array $filters): Builder
    {
        return PosSaleReturnItem::query()->where('tenant_id', $context->tenantId())
            ->whereHas('saleReturn', fn (Builder $query) => $query->whereIn('id', $this->returnsQuery($context, $filters)->select('id')));
    }

    /** @param array{from?: string, to?: string, register_id?: int} $filters */
    private function cashMovementsQuery(TenantContext $context, array $filters): Builder
    {
        return PosCashMovement::query()->where('tenant_id', $context->tenantId())
            ->whereHas('shift.register', fn (Builder $query) => $query->where('branch_id', $context->branch()?->getKey())
                ->when($filters['register_id'] ?? null, fn (Builder $registerQuery, int $registerId) => $registerQuery->whereKey($registerId)))
            ->when($filters['from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('recorded_at', '>=', $date))
            ->when($filters['to'] ?? null, fn (Builder $query, string $date) => $query->whereDate('recorded_at', '<=', $date));
    }

    /** @param array<int, scalar|null> $values
     * @return array<int, scalar|null>
     */
    private function safeCsvRow(array $values): array
    {
        return array_map(static function (mixed $value): mixed {
            if (! is_string($value)) {
                return $value;
            }

            return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
        }, $values);
    }
}
