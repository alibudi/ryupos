<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Tenancy\TenantContext;
use App\Models\Modules\Inventory\Models\InventoryWorkflowEvent;
use App\Models\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Enums\StockDocumentType;
use App\Modules\Inventory\Services\WarehouseAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DispatchStockTransfer
{
    public function __construct(private readonly PostStockDocument $postStockDocument) {}

    public function handle(TenantContext $context, StockTransfer $transfer): StockTransfer
    {
        Gate::authorize('tenant.permission', 'inventory.transfers.manage');
        abort_if($transfer->tenant_id !== $context->tenantId() || $context->branch() === null, 404);
        abort_unless(app(WarehouseAccess::class)->canAccess($context, $transfer->sourceWarehouse)
            && app(WarehouseAccess::class)->canAccess($context, $transfer->destinationWarehouse), 404);

        return DB::transaction(function () use ($context, $transfer): StockTransfer {
            $locked = StockTransfer::query()->where('tenant_id', $context->tenantId())->whereKey($transfer->getKey())
                ->lockForUpdate()->with(['items', 'sourceWarehouse', 'destinationWarehouse'])->firstOrFail();
            if ($locked->status !== 'submitted') {
                throw ValidationException::withMessages(['transfer' => 'Only a submitted transfer can be dispatched.']);
            }
            if ($locked->created_by_user_id === $context->user()->getKey()) {
                throw ValidationException::withMessages(['transfer' => 'The transfer submitter cannot approve and dispatch their own transfer.']);
            }

            $this->postStockDocument->handle(
                $context->tenant(),
                $context->user(),
                $locked->sourceWarehouse,
                StockDocumentType::TransferOut,
                $locked->items->map(fn ($item): array => ['product_id' => $item->product_id, 'quantity' => $item->quantity])->all(),
                'transfer-'.$locked->getKey().'-out',
                $locked->reference ?? $locked->transfer_number,
                $locked->reason,
            );

            $locked->forceFill([
                'status' => 'in_transit',
                'approved_by_user_id' => $context->user()->getKey(),
                'dispatched_by_user_id' => $context->user()->getKey(),
                'approved_at' => now(),
                'dispatched_at' => now(),
            ])->save();
            InventoryWorkflowEvent::query()->create([
                'tenant_id' => $locked->tenant_id,
                'warehouse_id' => $locked->source_warehouse_id,
                'actor_user_id' => $context->user()->getKey(),
                'subject_type' => 'transfer',
                'subject_id' => $locked->getKey(),
                'event_type' => 'dispatched',
                'reason' => $locked->reason,
                'metadata' => ['destination_warehouse_id' => $locked->destination_warehouse_id],
            ]);

            return $locked;
        }, 3);
    }
}
