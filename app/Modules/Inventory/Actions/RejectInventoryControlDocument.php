<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Tenancy\TenantContext;
use App\Models\Modules\Inventory\Models\InventoryControlDocument;
use App\Models\Modules\Inventory\Models\InventoryWorkflowEvent;
use App\Modules\Inventory\Services\WarehouseAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RejectInventoryControlDocument
{
    public function handle(TenantContext $context, InventoryControlDocument $document, string $reason): InventoryControlDocument
    {
        abort_if($document->tenant_id !== $context->tenantId() || $context->branch() === null, 404);
        abort_unless(app(WarehouseAccess::class)->canAccess($context, $document->warehouse), 404);
        Gate::authorize('tenant.permission', $document->type === 'adjustment'
            ? 'inventory.adjustments.approve'
            : 'inventory.opnames.approve');

        return DB::transaction(function () use ($context, $document, $reason): InventoryControlDocument {
            $locked = InventoryControlDocument::query()
                ->where('tenant_id', $context->tenantId())
                ->whereKey($document->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'submitted') {
                throw ValidationException::withMessages(['document' => 'Only submitted inventory control documents can be rejected.']);
            }

            if ($locked->submitted_by_user_id === $context->user()->getKey()) {
                throw ValidationException::withMessages(['document' => 'The submitter cannot reject their own inventory control document.']);
            }

            $locked->forceFill([
                'status' => 'rejected',
                'rejected_by_user_id' => $context->user()->getKey(),
                'rejection_reason' => $reason,
                'rejected_at' => now(),
            ])->save();
            InventoryWorkflowEvent::query()->create([
                'tenant_id' => $locked->tenant_id,
                'warehouse_id' => $locked->warehouse_id,
                'actor_user_id' => $context->user()->getKey(),
                'subject_type' => $locked->type,
                'subject_id' => $locked->getKey(),
                'event_type' => 'rejected',
                'reason' => $reason,
            ]);

            return $locked;
        }, 3);
    }
}
