<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Tenancy\TenantContext;
use App\Models\Modules\Inventory\Models\InventoryBalance;
use App\Models\Modules\Inventory\Models\InventoryControlDocument;
use App\Models\Modules\Inventory\Models\InventoryControlItem;
use App\Models\Modules\Inventory\Models\InventoryMovement;
use App\Models\Modules\Inventory\Models\InventoryWorkflowEvent;
use App\Models\Modules\Inventory\Models\Product;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\WarehouseAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StartStockOpname
{
    public function handle(TenantContext $context, Warehouse $warehouse, string $idempotencyKey, string $reason): InventoryControlDocument
    {
        Gate::authorize('tenant.permission', 'inventory.opnames.submit');
        $tenant = $context->tenant();
        $actor = $context->user();
        abort_if($context->branch() === null || $warehouse->tenant_id !== $tenant->getKey() || $warehouse->status !== 'active', 404);
        abort_unless(app(WarehouseAccess::class)->canAccess($context, $warehouse), 404);

        return DB::transaction(function () use ($tenant, $actor, $warehouse, $idempotencyKey, $reason): InventoryControlDocument {
            $tenant->newQuery()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();
            $existing = InventoryControlDocument::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                $expectedHash = hash('sha256', json_encode([
                    'warehouse_id' => $warehouse->getKey(),
                    'reason' => $reason,
                    'type' => 'opname',
                ], JSON_THROW_ON_ERROR));
                if (! hash_equals($existing->request_hash, $expectedHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This request key was already used for a different document.']);
                }

                return $existing->load(['items.product.unit', 'warehouse']);
            }

            $products = Product::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('status', 'active')
                ->with('unit')
                ->orderBy('id')
                ->limit(501)
                ->get();

            if ($products->isEmpty() || $products->count() > 500) {
                throw ValidationException::withMessages(['warehouse_id' => 'A stock opname requires between 1 and 500 active products.']);
            }

            $balances = InventoryBalance::query()
                ->where('warehouse_id', $warehouse->getKey())
                ->whereIn('product_id', $products->modelKeys())
                ->lockForUpdate()
                ->get()
                ->keyBy('product_id');
            $movementIds = InventoryMovement::query()
                ->where('warehouse_id', $warehouse->getKey())
                ->selectRaw('product_id, MAX(id) AS movement_id')
                ->groupBy('product_id')
                ->pluck('movement_id', 'product_id');
            $snapshotAt = now();
            $requestHash = hash('sha256', json_encode([
                'warehouse_id' => $warehouse->getKey(),
                'reason' => $reason,
                'type' => 'opname',
            ], JSON_THROW_ON_ERROR));

            $document = InventoryControlDocument::query()->create([
                'tenant_id' => $tenant->getKey(),
                'warehouse_id' => $warehouse->getKey(),
                'created_by_user_id' => $actor->getKey(),
                'document_number' => 'OPN-'.now()->format('Ymd').'-'.Str::upper(Str::random(8)),
                'type' => 'opname',
                'status' => 'draft',
                'reason' => $reason,
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'snapshot_at' => $snapshotAt,
            ]);

            foreach ($products as $product) {
                InventoryControlItem::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'inventory_control_document_id' => $document->getKey(),
                    'product_id' => $product->getKey(),
                    'snapshot_quantity' => $balances->get($product->getKey())?->quantity_on_hand ?? '0.000',
                    'snapshot_movement_id' => $movementIds->get($product->getKey()),
                ]);
            }

            InventoryWorkflowEvent::query()->create([
                'tenant_id' => $tenant->getKey(),
                'warehouse_id' => $warehouse->getKey(),
                'actor_user_id' => $actor->getKey(),
                'subject_type' => 'opname',
                'subject_id' => $document->getKey(),
                'event_type' => 'snapshot_created',
                'reason' => $reason,
                'metadata' => ['item_count' => $products->count(), 'snapshot_at' => $snapshotAt->toIso8601String()],
            ]);

            return $document->load(['items.product.unit', 'warehouse']);
        }, 3);
    }
}
