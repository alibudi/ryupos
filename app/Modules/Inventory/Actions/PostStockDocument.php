<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Tenancy\TenantContext;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\Inventory\Models\InventoryBalance;
use App\Models\Modules\Inventory\Models\InventoryMovement;
use App\Models\Modules\Inventory\Models\OutletWarehouse;
use App\Models\Modules\Inventory\Models\Product;
use App\Models\Modules\Inventory\Models\StockDocument;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Models\User;
use App\Modules\Inventory\Enums\StockDocumentType;
use App\Modules\Inventory\Services\InventoryQuantity;
use App\Modules\Inventory\Services\WarehouseAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class PostStockDocument
{
    /** @param array<int, array{product_id: int, quantity: string}> $items */
    public function handle(
        Tenant $tenant,
        User $actor,
        Warehouse $warehouse,
        StockDocumentType $type,
        array $items,
        string $idempotencyKey,
        ?string $reference = null,
        ?string $reason = null,
        ?string $sourceName = null,
    ): StockDocument {
        $context = app(TenantContext::class);

        if (! $context->belongsToUser($actor) || $context->tenantId() !== $tenant->getKey()) {
            abort(404);
        }

        if ($context->branch() === null || $warehouse->tenant_id !== $tenant->getKey() || $warehouse->status !== 'active') {
            abort(404);
        }

        if (! OutletWarehouse::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('branch_id', $context->branch()->getKey())
            ->where('warehouse_id', $warehouse->getKey())
            ->exists()
        ) {
            abort(404);
        }

        if (! app(WarehouseAccess::class)->canAccess($context, $warehouse)) {
            abort(404);
        }

        if ($items === [] || count($items) > 500) {
            throw ValidationException::withMessages(['items' => 'A stock document must contain between 1 and 500 items.']);
        }

        if ($type === StockDocumentType::Issue && trim((string) $reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required for stock issues.']);
        }

        $normalizedItems = array_map(static fn (array $item): array => [
            'product_id' => $item['product_id'],
            'quantity' => $item['quantity'],
        ], $items);
        usort($normalizedItems, static fn (array $left, array $right): int => $left['product_id'] <=> $right['product_id']);
        $requestHash = hash('sha256', json_encode([
            'warehouse_id' => $warehouse->getKey(),
            'type' => $type->value,
            'reference' => $reference,
            'source_name' => $sourceName,
            'reason' => $reason,
            'items' => $normalizedItems,
        ], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use (
            $tenant,
            $actor,
            $warehouse,
            $type,
            $normalizedItems,
            $idempotencyKey,
            $reference,
            $reason,
            $sourceName,
            $requestHash,
        ): StockDocument {
            Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();
            $existingDocument = StockDocument::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingDocument !== null) {
                if (! hash_equals($existingDocument->request_hash, $requestHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This request key was already used for a different stock document.']);
                }

                return $existingDocument->load(['items.product', 'warehouse']);
            }

            $productIds = array_column($normalizedItems, 'product_id');

            if (count($productIds) !== count(array_unique($productIds))) {
                throw ValidationException::withMessages(['items' => 'Each product can appear only once in a stock document.']);
            }

            $products = Product::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereIn('id', $productIds)
                ->where('status', 'active')
                ->with('unit')
                ->orderBy('id')
                ->get()
                ->keyBy('id');

            if ($products->count() !== count($productIds)) {
                throw ValidationException::withMessages(['items' => 'One or more products are unavailable in this tenant.']);
            }

            $quantityService = app(InventoryQuantity::class);
            $quantities = [];

            foreach ($normalizedItems as $item) {
                $product = $products->get($item['product_id']);

                if (! is_string($item['quantity']) || $product === null || $product->unit->status !== 'active') {
                    throw ValidationException::withMessages(['items' => 'Every stock item needs a valid quantity and product.']);
                }

                try {
                    $quantities[$item['product_id']] = $quantityService->toMilliUnits($item['quantity'], $product->unit->decimal_places);
                } catch (InvalidArgumentException $exception) {
                    throw ValidationException::withMessages(['items' => $exception->getMessage()]);
                }

                if ($quantities[$item['product_id']] < 1) {
                    throw ValidationException::withMessages(['items' => 'Stock quantities must be greater than zero.']);
                }
            }

            if ($type === StockDocumentType::Opening) {
                $openingAlreadyExists = InventoryMovement::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('warehouse_id', $warehouse->getKey())
                    ->whereIn('product_id', $productIds)
                    ->exists();

                if ($openingAlreadyExists) {
                    throw ValidationException::withMessages(['type' => 'Opening stock can only be posted once for each product and warehouse.']);
                }
            }

            $document = StockDocument::query()->create([
                'tenant_id' => $tenant->getKey(),
                'warehouse_id' => $warehouse->getKey(),
                'actor_user_id' => $actor->getKey(),
                'document_number' => 'STK-'.now()->format('Ymd').'-'.Str::upper(Str::random(10)),
                'type' => $type->value,
                'status' => 'posted',
                'reference' => $reference,
                'source_name' => $sourceName,
                'reason' => $reason,
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'posted_at' => now(),
            ]);

            foreach ($normalizedItems as $item) {
                $productId = $item['product_id'];
                $balance = InventoryBalance::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('warehouse_id', $warehouse->getKey())
                    ->where('product_id', $productId)
                    ->lockForUpdate()
                    ->first();

                if ($balance === null) {
                    $balance = InventoryBalance::query()->create([
                        'tenant_id' => $tenant->getKey(),
                        'warehouse_id' => $warehouse->getKey(),
                        'product_id' => $productId,
                        'quantity_on_hand' => '0.000',
                    ]);
                }

                $currentQuantity = $quantityService->toMilliUnits($balance->quantity_on_hand, 3);
                $itemQuantity = $quantities[$productId];
                $nextQuantity = $type->direction() === 'out'
                    ? $currentQuantity - $itemQuantity
                    : $currentQuantity + $itemQuantity;

                if ($nextQuantity < 0) {
                    throw ValidationException::withMessages(['items' => 'Insufficient stock for one or more products.']);
                }

                try {
                    $nextQuantityValue = $quantityService->fromMilliUnits($nextQuantity);
                } catch (InvalidArgumentException $exception) {
                    throw ValidationException::withMessages(['items' => 'The resulting stock balance is outside the supported range.']);
                }

                $documentItem = $document->items()->create([
                    'tenant_id' => $tenant->getKey(),
                    'product_id' => $productId,
                    'quantity' => $quantityService->fromMilliUnits($itemQuantity),
                ]);
                $balance->forceFill(['quantity_on_hand' => $nextQuantityValue])->save();
                InventoryMovement::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'warehouse_id' => $warehouse->getKey(),
                    'product_id' => $productId,
                    'stock_document_id' => $document->getKey(),
                    'stock_document_item_id' => $documentItem->getKey(),
                    'actor_user_id' => $actor->getKey(),
                    'movement_type' => $type->movementType(),
                    'direction' => $type->direction(),
                    'quantity' => $quantityService->fromMilliUnits($itemQuantity),
                    'posted_at' => $document->posted_at,
                ]);
            }

            return $document->load(['items.product', 'warehouse']);
        }, 3);
    }
}
