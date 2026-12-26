<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Tenancy\TenantContext;
use App\Models\Modules\Inventory\Models\InventoryControlDocument;
use App\Models\Modules\Inventory\Models\InventoryControlItem;
use App\Models\Modules\Inventory\Models\InventoryWorkflowEvent;
use App\Models\Modules\Inventory\Models\Product;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\InventoryQuantity;
use App\Modules\Inventory\Services\WarehouseAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SubmitInventoryAdjustment
{
    /** @param array<int, array{product_id: int, direction: string, quantity: string}> $items */
    public function handle(
        TenantContext $context,
        Warehouse $warehouse,
        array $items,
        string $reason,
        string $idempotencyKey,
        ?string $reference = null,
    ): InventoryControlDocument {
        Gate::authorize('tenant.permission', 'inventory.adjustments.submit');
        $tenant = $context->tenant();
        $actor = $context->user();
        $branch = $context->branch();

        abort_if($branch === null || $warehouse->tenant_id !== $tenant->getKey() || $warehouse->status !== 'active', 404);
        abort_unless(app(WarehouseAccess::class)->canAccess($context, $warehouse), 404);

        if ($items === [] || count($items) > 500) {
            throw ValidationException::withMessages(['items' => 'An adjustment must contain between 1 and 500 products.']);
        }

        $normalizedItems = $this->normalizeItems($tenant->getKey(), $items);
        $requestHash = hash('sha256', json_encode([
            'warehouse_id' => $warehouse->getKey(),
            'reason' => $reason,
            'reference' => $reference,
            'items' => $normalizedItems,
        ], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($tenant, $warehouse, $actor, $normalizedItems, $reason, $idempotencyKey, $reference, $requestHash): InventoryControlDocument {
            $tenant->newQuery()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();
            $existing = InventoryControlDocument::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                if (! hash_equals($existing->request_hash, $requestHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This request key was already used for a different adjustment.']);
                }

                return $existing->load(['items.product', 'warehouse']);
            }

            $document = InventoryControlDocument::query()->create([
                'tenant_id' => $tenant->getKey(),
                'warehouse_id' => $warehouse->getKey(),
                'created_by_user_id' => $actor->getKey(),
                'submitted_by_user_id' => $actor->getKey(),
                'document_number' => 'ADJ-'.now()->format('Ymd').'-'.Str::upper(Str::random(8)),
                'type' => 'adjustment',
                'status' => 'submitted',
                'reference' => $reference,
                'reason' => $reason,
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'submitted_at' => now(),
            ]);

            foreach ($normalizedItems as $item) {
                InventoryControlItem::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'inventory_control_document_id' => $document->getKey(),
                    'product_id' => $item['product_id'],
                    'adjustment_quantity' => $item['signed_quantity'],
                ]);
            }

            InventoryWorkflowEvent::query()->create([
                'tenant_id' => $tenant->getKey(),
                'warehouse_id' => $warehouse->getKey(),
                'actor_user_id' => $actor->getKey(),
                'subject_type' => 'adjustment',
                'subject_id' => $document->getKey(),
                'event_type' => 'submitted',
                'reason' => $reason,
                'metadata' => ['items' => $normalizedItems],
            ]);

            return $document->load(['items.product', 'warehouse']);
        }, 3);
    }

    /** @param array<int, array{product_id: int, direction: string, quantity: string}> $items
     * @return array<int, array{product_id: int, signed_quantity: string}>
     */
    private function normalizeItems(int $tenantId, array $items): array
    {
        $products = Product::query()
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->with('unit')
            ->whereIn('id', array_column($items, 'product_id'))
            ->get()
            ->keyBy('id');
        $normalized = [];

        foreach ($items as $item) {
            $product = $products->get($item['product_id']);
            if ($product === null || ! in_array($item['direction'], ['increase', 'decrease'], true)) {
                throw ValidationException::withMessages(['items' => 'Select active tenant products and a valid adjustment direction.']);
            }

            try {
                $milliUnits = app(InventoryQuantity::class)->toMilliUnits($item['quantity'], $product->unit->decimal_places);
            } catch (\InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['items' => $exception->getMessage()]);
            }

            if ($milliUnits < 1) {
                throw ValidationException::withMessages(['items' => 'Adjustment quantities must be greater than zero.']);
            }

            $normalized[] = [
                'product_id' => $product->getKey(),
                'signed_quantity' => ($item['direction'] === 'decrease' ? '-' : '').app(InventoryQuantity::class)->fromMilliUnits($milliUnits),
            ];
        }

        if (count(array_unique(array_column($normalized, 'product_id'))) !== count($normalized)) {
            throw ValidationException::withMessages(['items' => 'Each product can appear once in an adjustment.']);
        }

        usort($normalized, static fn (array $left, array $right): int => $left['product_id'] <=> $right['product_id']);

        return $normalized;
    }
}
