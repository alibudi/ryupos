<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Tenancy\TenantContext;
use App\Models\Modules\Inventory\Models\InventoryControlDocument;
use App\Models\Modules\Inventory\Models\InventoryMovement;
use App\Models\Modules\Inventory\Models\InventoryWorkflowEvent;
use App\Modules\Inventory\Enums\StockDocumentType;
use App\Modules\Inventory\Services\InventoryQuantity;
use App\Modules\Inventory\Services\WarehouseAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ApproveInventoryControlDocument
{
    public function __construct(
        private readonly PostStockDocument $postStockDocument,
        private readonly InventoryQuantity $quantities,
    ) {}

    public function handle(TenantContext $context, InventoryControlDocument $document): InventoryControlDocument
    {
        $tenant = $context->tenant();
        $actor = $context->user();
        $branch = $context->branch();

        abort_if($document->tenant_id !== $tenant->getKey() || $branch === null, 404);
        abort_unless(app(WarehouseAccess::class)->canAccess($context, $document->warehouse), 404);
        Gate::authorize('tenant.permission', $document->type === 'adjustment'
            ? 'inventory.adjustments.approve'
            : 'inventory.opnames.approve');

        return DB::transaction(function () use ($tenant, $actor, $document): InventoryControlDocument {
            $locked = InventoryControlDocument::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($document->getKey())
                ->lockForUpdate()
                ->with(['items.product.unit', 'warehouse'])
                ->firstOrFail();

            if ($locked->status !== 'submitted') {
                throw ValidationException::withMessages(['document' => 'Only submitted inventory control documents can be approved.']);
            }

            if ($locked->submitted_by_user_id === $actor->getKey()) {
                throw ValidationException::withMessages(['document' => 'The submitter cannot approve their own inventory control document.']);
            }

            if ($locked->items->isEmpty()) {
                throw ValidationException::withMessages(['document' => 'An inventory control document must contain items.']);
            }

            $quantitiesByDirection = ['in' => [], 'out' => []];

            foreach ($locked->items as $item) {
                if ($locked->type === 'adjustment') {
                    $signedQuantity = (string) $item->adjustment_quantity;
                    $isDecrease = str_starts_with($signedQuantity, '-');
                    $quantity = $isDecrease ? substr($signedQuantity, 1) : $signedQuantity;
                } elseif ($locked->type === 'opname') {
                    if ($item->counted_quantity === null) {
                        throw ValidationException::withMessages(['document' => 'Every stock opname item must have a physical count.']);
                    }

                    $latestMovementId = InventoryMovement::query()
                        ->where('tenant_id', $tenant->getKey())
                        ->where('warehouse_id', $locked->warehouse_id)
                        ->where('product_id', $item->product_id)
                        ->max('id');

                    if (($latestMovementId === null ? null : (int) $latestMovementId) !== $item->snapshot_movement_id) {
                        throw ValidationException::withMessages(['document' => 'Stock changed after this opname snapshot. Review the physical count and create a new opname.']);
                    }

                    $counted = $this->quantities->toMilliUnits((string) $item->counted_quantity, $item->product->unit->decimal_places);
                    $snapshot = $this->quantities->toMilliUnits((string) $item->snapshot_quantity, 3);
                    $variance = $counted - $snapshot;
                    if ($variance === 0) {
                        continue;
                    }

                    $isDecrease = $variance < 0;
                    $quantity = $this->quantities->fromMilliUnits(abs($variance));
                } else {
                    throw ValidationException::withMessages(['document' => 'This inventory control document type cannot be approved.']);
                }

                try {
                    $milliUnits = $this->quantities->toMilliUnits($quantity, $item->product->unit->decimal_places);
                } catch (\InvalidArgumentException $exception) {
                    throw ValidationException::withMessages(['items' => $exception->getMessage()]);
                }

                if ($milliUnits < 1) {
                    throw ValidationException::withMessages(['items' => 'Inventory control quantities must be greater than zero.']);
                }

                $quantitiesByDirection[$isDecrease ? 'out' : 'in'][] = [
                    'product_id' => $item->product_id,
                    'quantity' => $this->quantities->fromMilliUnits($milliUnits),
                ];
            }

            foreach (['in' => StockDocumentType::AdjustmentIn, 'out' => StockDocumentType::AdjustmentOut] as $direction => $stockType) {
                $items = $quantitiesByDirection[$direction];
                if ($items === []) {
                    continue;
                }

                $this->postStockDocument->handle(
                    $tenant,
                    $actor,
                    $locked->warehouse,
                    $stockType,
                    $items,
                    'control-'.$locked->getKey().'-'.$direction,
                    $locked->reference ?? $locked->document_number,
                    $locked->reason,
                );
            }

            $locked->forceFill([
                'status' => 'posted',
                'approved_by_user_id' => $actor->getKey(),
                'approved_at' => now(),
                'posted_at' => now(),
            ])->save();
            InventoryWorkflowEvent::query()->create([
                'tenant_id' => $locked->tenant_id,
                'warehouse_id' => $locked->warehouse_id,
                'actor_user_id' => $actor->getKey(),
                'subject_type' => $locked->type,
                'subject_id' => $locked->getKey(),
                'event_type' => 'approved_and_posted',
                'reason' => $locked->reason,
                'metadata' => ['movement_count' => count($quantitiesByDirection['in']) + count($quantitiesByDirection['out'])],
            ]);

            return $locked->load(['items.product', 'warehouse']);
        }, 3);
    }
}
