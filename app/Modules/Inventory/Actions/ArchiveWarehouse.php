<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Tenancy\TenantContext;
use App\Models\Modules\Inventory\Models\InventoryBalance;
use App\Models\Modules\Inventory\Models\OutletWarehouse;
use App\Models\Modules\Inventory\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ArchiveWarehouse
{
    public function handle(TenantContext $context, Warehouse $warehouse): void
    {
        abort_unless($context->tenantId() === $warehouse->tenant_id, 404);

        DB::transaction(function () use ($warehouse): void {
            $lockedWarehouse = Warehouse::query()->whereKey($warehouse->getKey())->lockForUpdate()->firstOrFail();
            $hasStock = InventoryBalance::query()
                ->where('warehouse_id', $lockedWarehouse->getKey())
                ->where('quantity_on_hand', '>', 0)
                ->exists();

            if ($hasStock) {
                throw ValidationException::withMessages(['warehouse' => 'Kosongkan saldo stok sebelum menonaktifkan gudang.']);
            }

            $defaultMappings = OutletWarehouse::query()
                ->where('warehouse_id', $lockedWarehouse->getKey())
                ->where('is_default', true)
                ->lockForUpdate()
                ->get();

            foreach ($defaultMappings as $mapping) {
                $replacement = OutletWarehouse::query()
                    ->where('tenant_id', $mapping->tenant_id)
                    ->where('branch_id', $mapping->branch_id)
                    ->where('warehouse_id', '!=', $lockedWarehouse->getKey())
                    ->whereHas('warehouse', fn ($query) => $query->where('status', 'active'))
                    ->lockForUpdate()
                    ->first();

                if ($replacement === null) {
                    throw ValidationException::withMessages(['warehouse' => 'Tambahkan gudang aktif pengganti sebelum menonaktifkan gudang utama outlet.']);
                }

                $mapping->update(['is_default' => false]);
                $replacement->update(['is_default' => true]);
            }

            $lockedWarehouse->update(['status' => 'inactive']);
        }, 3);
    }
}
