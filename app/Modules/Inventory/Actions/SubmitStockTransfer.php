<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Tenancy\TenantContext;
use App\Models\Modules\Inventory\Models\InventoryWorkflowEvent;
use App\Models\Modules\Inventory\Models\Product;
use App\Models\Modules\Inventory\Models\StockTransfer;
use App\Models\Modules\Inventory\Models\StockTransferItem;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\InventoryQuantity;
use App\Modules\Inventory\Services\WarehouseAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SubmitStockTransfer
{
    /** @param array<int, array{product_id: int, quantity: string}> $items */
    public function handle(
        TenantContext $context,
        Warehouse $source,
        Warehouse $destination,
        array $items,
        string $reason,
        string $idempotencyKey,
        ?string $reference = null,
    ): StockTransfer {
        Gate::authorize('tenant.permission', 'inventory.transfers.manage');
        $tenant = $context->tenant();
        $actor = $context->user();
        abort_if($context->branch() === null
            || $source->tenant_id !== $tenant->getKey()
            || $destination->tenant_id !== $tenant->getKey()
            || $source->getKey() === $destination->getKey()
            || $source->status !== 'active'
            || $destination->status !== 'active', 404);
        abort_unless(app(WarehouseAccess::class)->canAccess($context, $source)
            && app(WarehouseAccess::class)->canAccess($context, $destination), 404);

        if ($items === [] || count($items) > 500) {
            throw ValidationException::withMessages(['items' => 'A transfer must contain between 1 and 500 products.']);
        }

        $products = Product::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('status', 'active')
            ->with('unit')
            ->whereIn('id', array_column($items, 'product_id'))
            ->get()
            ->keyBy('id');
        $normalizedItems = [];
        foreach ($items as $item) {
            $product = $products->get($item['product_id']);
            if ($product === null) {
                throw ValidationException::withMessages(['items' => 'One or more products are unavailable in this tenant.']);
            }
            try {
                $quantity = app(InventoryQuantity::class)->toMilliUnits($item['quantity'], $product->unit->decimal_places);
            } catch (\InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['items' => $exception->getMessage()]);
            }
            if ($quantity < 1) {
                throw ValidationException::withMessages(['items' => 'Transfer quantities must be greater than zero.']);
            }
            $normalizedItems[] = ['product_id' => $product->getKey(), 'quantity' => app(InventoryQuantity::class)->fromMilliUnits($quantity)];
        }

        if (count(array_unique(array_column($normalizedItems, 'product_id'))) !== count($normalizedItems)) {
            throw ValidationException::withMessages(['items' => 'Each product can appear once in a transfer.']);
        }
        usort($normalizedItems, static fn (array $left, array $right): int => $left['product_id'] <=> $right['product_id']);
        $requestHash = hash('sha256', json_encode([
            'source' => $source->getKey(),
            'destination' => $destination->getKey(),
            'reference' => $reference,
            'reason' => $reason,
            'items' => $normalizedItems,
        ], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($tenant, $actor, $source, $destination, $normalizedItems, $reason, $idempotencyKey, $reference, $requestHash): StockTransfer {
            $tenant->newQuery()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();
            $existing = StockTransfer::query()->where('tenant_id', $tenant->getKey())->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                if (! hash_equals($existing->request_hash, $requestHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This request key was already used for a different transfer.']);
                }

                return $existing->load(['items.product', 'sourceWarehouse', 'destinationWarehouse']);
            }

            $transfer = StockTransfer::query()->create([
                'tenant_id' => $tenant->getKey(),
                'source_warehouse_id' => $source->getKey(),
                'destination_warehouse_id' => $destination->getKey(),
                'created_by_user_id' => $actor->getKey(),
                'transfer_number' => 'TRF-'.now()->format('Ymd').'-'.Str::upper(Str::random(8)),
                'status' => 'submitted',
                'reference' => $reference,
                'reason' => $reason,
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'submitted_at' => now(),
            ]);
            foreach ($normalizedItems as $item) {
                StockTransferItem::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'stock_transfer_id' => $transfer->getKey(),
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                ]);
            }
            InventoryWorkflowEvent::query()->create([
                'tenant_id' => $tenant->getKey(),
                'warehouse_id' => $source->getKey(),
                'actor_user_id' => $actor->getKey(),
                'subject_type' => 'transfer',
                'subject_id' => $transfer->getKey(),
                'event_type' => 'submitted',
                'reason' => $reason,
                'metadata' => ['destination_warehouse_id' => $destination->getKey(), 'items' => $normalizedItems],
            ]);

            return $transfer->load(['items.product', 'sourceWarehouse', 'destinationWarehouse']);
        }, 3);
    }
}
