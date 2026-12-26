<?php

namespace App\Modules\PointOfSales\Actions;

use App\Core\Tenancy\TenantContext;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\Inventory\Models\Product;
use App\Models\Modules\PointOfSales\Models\PosRegister;
use App\Models\Modules\PointOfSales\Models\PosSale;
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

class CompleteSale
{
    /** @param array{shift_id: int, idempotency_key: string, items: array<int, array{product_id: int, quantity: string, discount_idr?: int}>, payment_method: string, cash_received_idr?: int|null, payment_reference?: string|null} $data */
    public function handle(Tenant $tenant, User $cashier, array $data): PosSale
    {
        $context = app(TenantContext::class);
        abort_unless($context->belongsToUser($cashier) && $context->tenantId() === $tenant->getKey(), 404);
        abort_unless($context->branch() !== null, 404);

        $items = array_map(static fn (array $item): array => [
            'product_id' => (int) $item['product_id'],
            'quantity' => (string) $item['quantity'],
            'discount_idr' => (int) ($item['discount_idr'] ?? 0),
        ], $data['items']);
        if (collect($items)->contains(static fn (array $item): bool => $item['discount_idr'] > 0)) {
            Gate::authorize('tenant.permission', 'pos.discounts.apply');
        }
        usort($items, static fn (array $left, array $right): int => $left['product_id'] <=> $right['product_id']);
        $requestHash = hash('sha256', json_encode([
            'shift_id' => (int) $data['shift_id'],
            'items' => $items,
            'payment_method' => $data['payment_method'],
            'cash_received_idr' => $data['cash_received_idr'] ?? null,
            'payment_reference' => $data['payment_reference'] ?? null,
        ], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($tenant, $cashier, $context, $data, $items, $requestHash): PosSale {
            $tenant->newQuery()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();
            $existingSale = PosSale::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();

            if ($existingSale !== null) {
                if (! hash_equals($existingSale->request_hash, $requestHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'Kunci permintaan ini sudah dipakai untuk transaksi berbeda.']);
                }

                return $existingSale->load(['items', 'payments', 'register', 'shift']);
            }

            $shift = PosShift::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($data['shift_id'])
                ->where('cashier_user_id', $cashier->getKey())
                ->where('status', 'open')
                ->lockForUpdate()
                ->firstOrFail();
            $register = PosRegister::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('branch_id', $context->branch()->getKey())
                ->whereKey($shift->register_id)
                ->where('status', 'active')
                ->firstOrFail();

            if (count($items) !== count(array_unique(array_column($items, 'product_id')))) {
                throw ValidationException::withMessages(['items' => 'Produk yang sama hanya boleh muncul satu kali.']);
            }

            $products = Product::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereIn('id', array_column($items, 'product_id'))
                ->where('status', 'active')
                ->with('unit')
                ->orderBy('id')
                ->get()
                ->keyBy('id');

            if ($products->count() !== count($items)) {
                throw ValidationException::withMessages(['items' => 'Satu atau lebih produk tidak tersedia.']);
            }

            $quantities = app(InventoryQuantity::class);
            $normalizedItems = [];
            $subtotalIdr = 0;
            $discountTotalIdr = 0;
            $taxTotalIdr = 0;
            $totalIdr = 0;

            foreach ($items as $item) {
                $product = $products->get($item['product_id']);

                if ($product === null || $product->unit->status !== 'active') {
                    throw ValidationException::withMessages(['items' => 'Satuan produk tidak aktif.']);
                }

                try {
                    $quantityMilliUnits = $quantities->toMilliUnits($item['quantity'], $product->unit->decimal_places);
                } catch (InvalidArgumentException $exception) {
                    throw ValidationException::withMessages(['items' => $exception->getMessage()]);
                }

                $unitPriceIdr = (int) $product->selling_price_idr;
                if ($quantityMilliUnits < 1 || $unitPriceIdr > intdiv(PHP_INT_MAX - 500, $quantityMilliUnits)) {
                    throw ValidationException::withMessages(['items' => 'Jumlah atau harga produk di luar batas yang didukung.']);
                }

                $baseLineTotalIdr = intdiv(($unitPriceIdr * $quantityMilliUnits) + 500, 1000);
                $discountIdr = $item['discount_idr'];
                if ($discountIdr > $baseLineTotalIdr) {
                    throw ValidationException::withMessages(['items' => 'Diskon per item tidak boleh melebihi nilai item.']);
                }

                $discountedLineTotalIdr = $baseLineTotalIdr - $discountIdr;
                $taxRateBasisPoints = (int) $product->tax_rate_basis_points;
                if ($taxRateBasisPoints < 0 || $taxRateBasisPoints > 10000) {
                    throw ValidationException::withMessages(['items' => 'Tarif pajak produk di luar rentang yang didukung.']);
                }
                if ($taxRateBasisPoints > 0 && $discountedLineTotalIdr > intdiv(PHP_INT_MAX - 5000, $taxRateBasisPoints)) {
                    throw ValidationException::withMessages(['items' => 'Nilai pajak item di luar batas yang didukung.']);
                }

                $taxIdr = $taxRateBasisPoints === 0
                    ? 0
                    : intdiv(($discountedLineTotalIdr * $taxRateBasisPoints) + 5000, 10000);
                if ($baseLineTotalIdr > PHP_INT_MAX - $subtotalIdr
                    || $discountIdr > PHP_INT_MAX - $discountTotalIdr
                    || $taxIdr > PHP_INT_MAX - $taxTotalIdr
                    || $discountedLineTotalIdr > PHP_INT_MAX - $taxIdr - $totalIdr
                ) {
                    throw ValidationException::withMessages(['items' => 'Total transaksi di luar batas yang didukung.']);
                }

                $subtotalIdr += $baseLineTotalIdr;
                $discountTotalIdr += $discountIdr;
                $taxTotalIdr += $taxIdr;
                $lineTotalIdr = $discountedLineTotalIdr + $taxIdr;
                $totalIdr += $lineTotalIdr;
                $normalizedItems[] = [
                    'product' => $product,
                    'quantity' => $quantities->fromMilliUnits($quantityMilliUnits),
                    'quantity_milli_units' => $quantityMilliUnits,
                    'unit_price_idr' => $unitPriceIdr,
                    'discount_idr' => $discountIdr,
                    'tax_idr' => $taxIdr,
                    'tax_rate_basis_points' => $taxRateBasisPoints,
                    'line_total_idr' => $lineTotalIdr,
                ];
            }
            $cashReceivedIdr = $data['payment_method'] === 'cash' ? (int) ($data['cash_received_idr'] ?? 0) : null;
            if ($cashReceivedIdr !== null && $cashReceivedIdr < $totalIdr) {
                throw ValidationException::withMessages(['cash_received_idr' => 'Uang diterima kurang dari total transaksi.']);
            }

            $sale = PosSale::query()->create([
                'tenant_id' => $tenant->getKey(),
                'register_id' => $register->getKey(),
                'shift_id' => $shift->getKey(),
                'branch_id' => $context->branch()->getKey(),
                'warehouse_id' => $register->warehouse_id,
                'cashier_user_id' => $cashier->getKey(),
                'sale_number' => 'POS-'.now()->format('Ymd').'-'.Str::upper(Str::random(10)),
                'idempotency_key' => $data['idempotency_key'],
                'request_hash' => $requestHash,
                'status' => 'completed',
                'subtotal_idr' => $subtotalIdr,
                'discount_idr' => $discountTotalIdr,
                'tax_idr' => $taxTotalIdr,
                'total_idr' => $totalIdr,
                'sold_at' => now(),
            ]);

            $stockItems = [];
            foreach ($normalizedItems as $item) {
                $product = $item['product'];
                $sale->items()->create([
                    'tenant_id' => $tenant->getKey(),
                    'product_id' => $product->getKey(),
                    'product_name_snapshot' => $product->name,
                    'sku_snapshot' => $product->sku,
                    'quantity' => $item['quantity'],
                    'unit_price_idr' => $item['unit_price_idr'],
                    'discount_idr' => $item['discount_idr'],
                    'tax_idr' => $item['tax_idr'],
                    'tax_rate_basis_points' => $item['tax_rate_basis_points'],
                    'line_total_idr' => $item['line_total_idr'],
                ]);
                $stockItems[] = [
                    'product_id' => (int) $product->getKey(),
                    'quantity' => $item['quantity'],
                ];
            }

            $sale->payments()->create([
                'tenant_id' => $tenant->getKey(),
                'method' => $data['payment_method'],
                'amount_idr' => $totalIdr,
                'cash_received_idr' => $cashReceivedIdr,
                'change_idr' => $cashReceivedIdr === null ? 0 : $cashReceivedIdr - $totalIdr,
                'reference' => $data['payment_reference'] ?? null,
            ]);

            app(PostStockDocument::class)->handle(
                $tenant,
                $cashier,
                $register->warehouse,
                StockDocumentType::Issue,
                $stockItems,
                'pos-sale-'.hash('sha256', $data['idempotency_key']),
                $sale->sale_number,
                'Point of sales checkout',
                'POS',
            );

            if ($data['payment_method'] === 'cash') {
                $shift->forceFill([
                    'expected_closing_cash_idr' => $shift->expected_closing_cash_idr + $totalIdr,
                ])->save();
            }

            return $sale->load(['items', 'payments', 'register', 'shift']);
        }, 3);
    }
}
