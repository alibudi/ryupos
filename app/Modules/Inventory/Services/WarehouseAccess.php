<?php

namespace App\Modules\Inventory\Services;

use App\Core\Tenancy\TenantContext;
use App\Models\Core\Organization\Models\Branch;
use App\Models\Modules\Inventory\Models\OutletWarehouse;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Models\Modules\Inventory\Models\WarehouseUserAssignment;

class WarehouseAccess
{
    /** @return array<int, int> */
    public function idsForBranch(TenantContext $context, Branch $branch): array
    {
        if ($context->branch() === null || ! $context->branch()->is($branch)) {
            return [];
        }

        $outletWarehouseIds = OutletWarehouse::query()
            ->where('tenant_id', $context->tenantId())
            ->where('branch_id', $branch->getKey())
            ->pluck('warehouse_id');

        if ($context->allowsPermission('inventory.warehouses.manage')) {
            return $outletWarehouseIds->map(static fn (mixed $id): int => (int) $id)->all();
        }

        return WarehouseUserAssignment::query()
            ->where('tenant_id', $context->tenantId())
            ->where('tenant_membership_id', $context->membership()->getKey())
            ->whereIn('warehouse_id', $outletWarehouseIds)
            ->pluck('warehouse_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
    }

    public function canAccess(TenantContext $context, Warehouse $warehouse): bool
    {
        $branch = $context->branch();

        if ($branch === null || $context->tenantId() !== $warehouse->tenant_id || $warehouse->status !== 'active') {
            return false;
        }

        return in_array((int) $warehouse->getKey(), $this->idsForBranch($context, $branch), true);
    }
}
