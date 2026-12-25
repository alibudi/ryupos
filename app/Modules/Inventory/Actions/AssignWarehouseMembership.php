<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Tenancy\TenantContext;
use App\Models\Core\Authorization\Models\BranchRoleAssignment;
use App\Models\Core\Tenancy\Models\TenantMembership;
use App\Models\Modules\Inventory\Models\OutletWarehouse;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Models\Modules\Inventory\Models\WarehouseUserAssignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssignWarehouseMembership
{
    public function assign(TenantContext $context, Warehouse $warehouse, TenantMembership $membership): WarehouseUserAssignment
    {
        $branch = $context->branch();
        $tenant = $context->tenant();

        if ($branch === null || $warehouse->tenant_id !== $tenant->getKey() || $membership->tenant_id !== $tenant->getKey()) {
            abort(404);
        }

        $warehouseIsMapped = OutletWarehouse::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('warehouse_id', $warehouse->getKey())
            ->exists();
        $membershipHasBranchAccess = $membership->status === 'active' && BranchRoleAssignment::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('tenant_membership_id', $membership->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('role_scope', 'branch')
            ->whereHas('role', fn ($query) => $query->where('scope', 'branch')->where('status', 'active'))
            ->exists();

        if (! $warehouseIsMapped || ! $membershipHasBranchAccess) {
            throw ValidationException::withMessages(['membership_id' => 'Choose an active member assigned to this outlet.']);
        }

        return DB::transaction(fn (): WarehouseUserAssignment => WarehouseUserAssignment::query()->firstOrCreate([
            'tenant_id' => $tenant->getKey(),
            'warehouse_id' => $warehouse->getKey(),
            'tenant_membership_id' => $membership->getKey(),
        ]));
    }

    public function remove(TenantContext $context, Warehouse $warehouse, TenantMembership $membership): void
    {
        $branch = $context->branch();
        abort_if($branch === null || $warehouse->tenant_id !== $context->tenantId() || $membership->tenant_id !== $context->tenantId(), 404);

        abort_unless(OutletWarehouse::query()
            ->where('tenant_id', $context->tenantId())
            ->where('branch_id', $branch->getKey())
            ->where('warehouse_id', $warehouse->getKey())
            ->exists(), 404);

        WarehouseUserAssignment::query()
            ->where('tenant_id', $context->tenantId())
            ->where('warehouse_id', $warehouse->getKey())
            ->where('tenant_membership_id', $membership->getKey())
            ->delete();
    }
}
