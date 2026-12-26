<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Tenancy\TenantContext;
use App\Models\Modules\Inventory\Models\InventoryWorkflowEvent;
use App\Models\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Services\WarehouseAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RejectStockTransfer
{
    public function handle(TenantContext $context, StockTransfer $transfer, string $reason): StockTransfer
    {
        Gate::authorize('tenant.permission', 'inventory.transfers.manage');
        abort_if($transfer->tenant_id !== $context->tenantId() || $context->branch() === null, 404);
        abort_unless(app(WarehouseAccess::class)->canAccess($context, $transfer->sourceWarehouse), 404);

        return DB::transaction(function () use ($context, $transfer, $reason): StockTransfer {
            $locked = StockTransfer::query()->where('tenant_id', $context->tenantId())->whereKey($transfer->getKey())
                ->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'submitted') {
                throw ValidationException::withMessages(['transfer' => 'Only a submitted transfer can be rejected.']);
            }
            if ($locked->created_by_user_id === $context->user()->getKey()) {
                throw ValidationException::withMessages(['transfer' => 'The transfer submitter cannot reject their own transfer.']);
            }

            $locked->forceFill([
                'status' => 'rejected',
                'rejected_by_user_id' => $context->user()->getKey(),
                'rejection_reason' => $reason,
                'rejected_at' => now(),
            ])->save();
            InventoryWorkflowEvent::query()->create([
                'tenant_id' => $locked->tenant_id,
                'warehouse_id' => $locked->source_warehouse_id,
                'actor_user_id' => $context->user()->getKey(),
                'subject_type' => 'transfer',
                'subject_id' => $locked->getKey(),
                'event_type' => 'rejected',
                'reason' => $reason,
            ]);

            return $locked;
        }, 3);
    }
}
