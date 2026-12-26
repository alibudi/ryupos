<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Tenancy\TenantContext;
use App\Models\Modules\Inventory\Models\InventoryControlDocument;
use App\Models\Modules\Inventory\Models\InventoryWorkflowEvent;
use App\Modules\Inventory\Services\InventoryQuantity;
use App\Modules\Inventory\Services\WarehouseAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SubmitStockOpnameCounts
{
    public function __construct(private readonly InventoryQuantity $quantities) {}

    /** @param array<int, array{product_id: int, counted_quantity: string}> $counts */
    public function handle(TenantContext $context, InventoryControlDocument $document, array $counts): InventoryControlDocument
    {
        Gate::authorize('tenant.permission', 'inventory.opnames.submit');
        abort_if($document->tenant_id !== $context->tenantId() || $document->type !== 'opname' || $context->branch() === null, 404);
        abort_unless(app(WarehouseAccess::class)->canAccess($context, $document->warehouse), 404);

        return DB::transaction(function () use ($context, $document, $counts): InventoryControlDocument {
            $locked = InventoryControlDocument::query()
                ->where('tenant_id', $context->tenantId())
                ->whereKey($document->getKey())
                ->lockForUpdate()
                ->with(['items.product.unit'])
                ->firstOrFail();

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['document' => 'Only a draft stock opname can be submitted.']);
            }

            if (count($counts) !== $locked->items->count()
                || count(array_unique(array_column($counts, 'product_id'))) !== count($counts)
                || array_diff($locked->items->pluck('product_id')->all(), array_column($counts, 'product_id')) !== []
            ) {
                throw ValidationException::withMessages(['items' => 'Count every snapshot product exactly once before submitting the opname.']);
            }

            $countsByProduct = collect($counts)->keyBy('product_id');
            foreach ($locked->items as $item) {
                $counted = $countsByProduct->get($item->product_id)['counted_quantity'] ?? null;
                if (! is_string($counted)) {
                    throw ValidationException::withMessages(['items' => 'Every physical count must be provided as a quantity.']);
                }

                try {
                    $this->quantities->toMilliUnits($counted, $item->product->unit->decimal_places);
                } catch (\InvalidArgumentException $exception) {
                    throw ValidationException::withMessages(['items' => $exception->getMessage()]);
                }

                $item->forceFill(['counted_quantity' => $counted])->save();
            }

            $locked->forceFill([
                'status' => 'submitted',
                'submitted_by_user_id' => $context->user()->getKey(),
                'submitted_at' => now(),
            ])->save();
            InventoryWorkflowEvent::query()->create([
                'tenant_id' => $locked->tenant_id,
                'warehouse_id' => $locked->warehouse_id,
                'actor_user_id' => $context->user()->getKey(),
                'subject_type' => 'opname',
                'subject_id' => $locked->getKey(),
                'event_type' => 'counts_submitted',
                'reason' => $locked->reason,
                'metadata' => ['item_count' => count($counts)],
            ]);

            return $locked->load(['items.product.unit', 'warehouse']);
        }, 3);
    }
}
