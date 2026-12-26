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

class ReceiveStockTransfer
{
    public function __construct(private readonly PostStockDocument $postStockDocument) {}

    public function handle(TenantContext $context, StockTransfer $transfer): StockTransfer
    {
        Gate::authorize('tenant.permission', 'inventory.transfers.manage');
        abort_if($transfer->tenant_id !== $context->tenantId() || $context->branch() === null, 404);
        abort_unless(app(WarehouseAccess::class)->canAccess($context, $transfer->destinationWarehouse), 404);

        return DB::transaction(function () use ($context, $transfer): StockTransfer {
            $locked = StockTransfer::query()->where('tenant_id', $context->tenantId())->whereKey($transfer->getKey())
                ->lockForUpdate()->with(['items', 'destinationWarehouse'])->firstOrFail();
            if ($locked->status !== 'in_transit') {
                throw ValidationException::withMessages(['transfer' => 'Only a dispatched transfer can be received.']);
            }

            $this->postStockDocument->handle(
                $context->tenant(),
                $context->user(),
                $locked->destinationWarehouse,
                StockDocumentType::TransferIn,
                $locked->items->map(fn ($item): array => ['product_id' => $item->product_id, 'quantity' => $item->quantity])->all(),
                'transfer-'.$locked->getKey().'-in',
                $locked->reference ?? $locked->transfer_number,
                $locked->reason,
            );
            $locked->forceFill([
                'status' => 'received',
                'received_by_user_id' => $context->user()->getKey(),
                'received_at' => now(),
            ])->save();
            InventoryWorkflowEvent::query()->create([
                'tenant_id' => $locked->tenant_id,
                'warehouse_id' => $locked->destination_warehouse_id,
                'actor_user_id' => $context->user()->getKey(),
                'subject_type' => 'transfer',
                'subject_id' => $locked->getKey(),
                'event_type' => 'received',
                'reason' => $locked->reason,
                'metadata' => ['source_warehouse_id' => $locked->source_warehouse_id],
            ]);

            return $locked;
        }, 3);
    }
}
