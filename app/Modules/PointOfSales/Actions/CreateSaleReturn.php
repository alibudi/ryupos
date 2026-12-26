<?php

namespace App\Modules\PointOfSales\Actions;

use App\Core\Tenancy\TenantContext;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\PointOfSales\Models\PosCashMovement;
use App\Models\Modules\PointOfSales\Models\PosSale;
use App\Models\Modules\PointOfSales\Models\PosSaleItem;
use App\Models\Modules\PointOfSales\Models\PosSaleReturn;
use App\Models\Modules\PointOfSales\Models\PosSaleReturnItem;
use App\Models\Modules\PointOfSales\Models\PosShift;
use App\Models\User;
use App\Modules\Inventory\Actions\PostStockDocument;
use App\Modules\Inventory\Enums\StockDocumentType;
use App\Modules\Inventory\Services\InventoryQuantity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CreateSaleReturn
{
    public function __construct(private readonly PostStockDocument $postStockDocument) {}

    /** @param array{sale_id: int, reason: string, idempotency_key: string, payment_confirmed: bool, refund_reference?: string|null, items: array<int, array{sale_item_id: int, quantity: string, restock: bool}>} $data */
    public function handle(Tenant $tenant, User $actor, array $data): PosSaleReturn
    {
        $context = app(TenantContext::class);
        abort_unless($context->belongsToUser($actor) && $context->tenantId() === $tenant->getKey(), 404);
        abort_if($context->branch() === null, 404);
        Gate::authorize('tenant.permission', 'pos.returns.manage');

        $items = $data['items'];
        usort($items, static fn (array $left, array $right): int => $left['sale_item_id'] <=> $right['sale_item_id']);
        $requestHash = hash('sha256', json_encode([
            'sale_id' => $data['sale_id'],
            'reason' => trim($data['reason']),
            'refund_reference' => $data['refund_reference'] ?? null,
            'items' => $items,
        ], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($tenant, $actor, $context, $data, $items, $requestHash): PosSaleReturn {
            Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();
            $sale = PosSale::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('branch_id', $context->branch()->getKey())
                ->whereKey($data['sale_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $existing = PosSaleReturn::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();

            if ($existing !== null) {
                if (! hash_equals($existing->request_hash, $requestHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'Kunci ini telah digunakan untuk retur dengan data berbeda.']);
                }

                return $existing->load('items');
            }

            if ($sale->status !== 'completed') {
                throw ValidationException::withMessages(['sale_id' => 'Hanya transaksi selesai yang dapat diretur.']);
            }

            $payment = $sale->payments()->firstOrFail();
            if ($payment->method !== 'cash' && (! $data['payment_confirmed'] || blank($data['refund_reference'] ?? null))) {
                throw ValidationException::withMessages(['payment_confirmed' => 'Konfirmasi refund manual dan referensi refund diperlukan.']);
            }
            if ($payment->method === 'cash' && $data['refund_reference'] !== null) {
                throw ValidationException::withMessages(['refund_reference' => 'Refund tunai tidak menerima referensi pembayaran.']);
            }

            $saleItems = PosSaleItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('sale_id', $sale->getKey())
                ->whereIn('id', array_column($items, 'sale_item_id'))
                ->with(['product.unit'])
                ->orderBy('id')
                ->get()
                ->keyBy('id');

            if ($saleItems->count() !== count($items)) {
                throw ValidationException::withMessages(['items' => 'Satu atau lebih baris sale tidak termasuk transaksi ini.']);
            }

            $quantityService = app(InventoryQuantity::class);
            $normalizedItems = [];
            $stockItems = [];
            $refundTotalIdr = 0;

            foreach ($items as $item) {
                $saleItem = $saleItems->get($item['sale_item_id']);
                if ($saleItem === null) {
                    throw ValidationException::withMessages(['items' => 'Baris sale tidak ditemukan.']);
                }

                try {
                    $soldMilliUnits = $quantityService->toMilliUnits((string) $saleItem->quantity, 3);
                    $returnMilliUnits = $quantityService->toMilliUnits($item['quantity'], $saleItem->product->unit->decimal_places);
                } catch (InvalidArgumentException $exception) {
                    throw ValidationException::withMessages(['items' => $exception->getMessage()]);
                }

                $priorItems = PosSaleReturnItem::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('sale_item_id', $saleItem->getKey())
                    ->get(['quantity', 'subtotal_idr', 'discount_idr', 'tax_idr', 'refund_amount_idr']);
                $priorQuantity = 0;
                $priorSubtotalIdr = 0;
                $priorDiscountIdr = 0;
                $priorTaxIdr = 0;
                $priorRefundIdr = 0;
                foreach ($priorItems as $priorItem) {
                    $priorQuantity += $quantityService->toMilliUnits((string) $priorItem->quantity, 3);
                    $priorSubtotalIdr += $priorItem->subtotal_idr;
                    $priorDiscountIdr += $priorItem->discount_idr;
                    $priorTaxIdr += $priorItem->tax_idr;
                    $priorRefundIdr += $priorItem->refund_amount_idr;
                }

                if ($returnMilliUnits < 1 || $returnMilliUnits > $soldMilliUnits - $priorQuantity) {
                    throw ValidationException::withMessages(['items' => 'Jumlah retur melebihi sisa kuantitas yang dapat diretur.']);
                }

                $cumulativeQuantity = $priorQuantity + $returnMilliUnits;
                $originalSubtotalIdr = $this->roundedProduct($saleItem->unit_price_idr, $soldMilliUnits);
                $targetSubtotalIdr = $this->proRata($originalSubtotalIdr, $cumulativeQuantity, $soldMilliUnits);
                $targetDiscountIdr = $this->proRata($saleItem->discount_idr, $cumulativeQuantity, $soldMilliUnits);
                $targetTaxIdr = $this->proRata($saleItem->tax_idr, $cumulativeQuantity, $soldMilliUnits);
                $subtotalIdr = $targetSubtotalIdr - $priorSubtotalIdr;
                $discountIdr = $targetDiscountIdr - $priorDiscountIdr;
                $taxIdr = $targetTaxIdr - $priorTaxIdr;
                $refundIdr = $subtotalIdr - $discountIdr + $taxIdr;

                if ($discountIdr > $subtotalIdr || $refundIdr < 0 || $refundIdr > PHP_INT_MAX - $refundTotalIdr) {
                    throw ValidationException::withMessages(['items' => 'Nilai refund baris sale tidak valid.']);
                }

                $refundTotalIdr += $refundIdr;
                $normalizedItems[] = [
                    'sale_item' => $saleItem,
                    'quantity' => $quantityService->fromMilliUnits($returnMilliUnits),
                    'subtotal_idr' => $subtotalIdr,
                    'discount_idr' => $discountIdr,
                    'tax_idr' => $taxIdr,
                    'refund_amount_idr' => $refundIdr,
                    'restock' => $item['restock'],
                ];

                if ($item['restock']) {
                    Gate::authorize('tenant.permission', 'inventory.stocks.post');
                    $stockItems[] = [
                        'product_id' => (int) $saleItem->product_id,
                        'quantity' => $quantityService->fromMilliUnits($returnMilliUnits),
                    ];
                }
            }

            $return = PosSaleReturn::query()->create([
                'tenant_id' => $tenant->getKey(),
                'sale_id' => $sale->getKey(),
                'actor_user_id' => $actor->getKey(),
                'return_number' => 'RET-'.now()->format('Ymd').'-'.Str::upper(Str::random(10)),
                'idempotency_key' => $data['idempotency_key'],
                'request_hash' => $requestHash,
                'reason' => trim($data['reason']),
                'refund_method' => $payment->method,
                'refund_amount_idr' => $refundTotalIdr,
                'refund_reference' => $data['refund_reference'] ?? null,
                'returned_at' => now(),
            ]);

            foreach ($normalizedItems as $item) {
                $saleItem = $item['sale_item'];
                $return->items()->create([
                    'tenant_id' => $tenant->getKey(),
                    'sale_item_id' => $saleItem->getKey(),
                    'product_id' => $saleItem->product_id,
                    'quantity' => $item['quantity'],
                    'subtotal_idr' => $item['subtotal_idr'],
                    'discount_idr' => $item['discount_idr'],
                    'tax_idr' => $item['tax_idr'],
                    'refund_amount_idr' => $item['refund_amount_idr'],
                    'restocked' => $item['restock'],
                ]);
            }

            if ($stockItems !== []) {
                $this->postStockDocument->handle(
                    $tenant,
                    $actor,
                    $sale->warehouse,
                    StockDocumentType::SaleReturnIn,
                    $stockItems,
                    'pos-return-'.hash('sha256', $data['idempotency_key']),
                    $return->return_number,
                    $return->reason,
                    'POS sale return',
                );
            }

            if ($payment->method === 'cash' && $refundTotalIdr > 0) {
                $shift = PosShift::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('register_id', $sale->register_id)
                    ->where('status', 'open')
                    ->lockForUpdate()
                    ->first();
                if ($shift === null || $shift->expected_closing_cash_idr < $refundTotalIdr) {
                    throw ValidationException::withMessages(['refund' => 'Refund tunai membutuhkan shift register yang aktif dengan saldo kas mencukupi.']);
                }

                $shift->forceFill([
                    'expected_closing_cash_idr' => $shift->expected_closing_cash_idr - $refundTotalIdr,
                ])->save();
                PosCashMovement::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'shift_id' => $shift->getKey(),
                    'actor_user_id' => $actor->getKey(),
                    'kind' => 'refund',
                    'amount_idr' => $refundTotalIdr,
                    'reason' => 'Refund '.$return->return_number,
                    'idempotency_key' => 'pos-return-refund-'.hash('sha256', $data['idempotency_key']),
                    'request_hash' => hash('sha256', $data['idempotency_key'].':'.$refundTotalIdr),
                    'recorded_at' => now(),
                ]);
            }

            return $return->load('items');
        }, 3);
    }

    private function roundedProduct(int $unitPriceIdr, int $quantityMilliUnits): int
    {
        if ($unitPriceIdr > intdiv(PHP_INT_MAX - 500, $quantityMilliUnits)) {
            throw ValidationException::withMessages(['items' => 'Nilai retur berada di luar rentang.']);
        }

        return intdiv(($unitPriceIdr * $quantityMilliUnits) + 500, 1000);
    }

    private function proRata(int $amountIdr, int $cumulativeQuantity, int $soldQuantity): int
    {
        if ($cumulativeQuantity >= $soldQuantity) {
            return $amountIdr;
        }
        if ($amountIdr > intdiv(PHP_INT_MAX - intdiv($soldQuantity, 2), $cumulativeQuantity)) {
            throw ValidationException::withMessages(['items' => 'Nilai refund berada di luar rentang.']);
        }

        return intdiv(($amountIdr * $cumulativeQuantity) + intdiv($soldQuantity, 2), $soldQuantity);
    }
}
