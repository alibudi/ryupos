<?php

namespace App\Http\Controllers\Modules\Inventory;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Inventory\StoreWarehouseUserAssignmentRequest;
use App\Models\Core\Tenancy\Models\TenantMembership;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Actions\AssignWarehouseMembership;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WarehouseUserAssignmentController extends Controller
{
    public function store(
        StoreWarehouseUserAssignmentRequest $request,
        TenantContext $context,
        AssignWarehouseMembership $assignWarehouseMembership,
    ): RedirectResponse {
        $warehouseModel = Warehouse::query()->findOrFail($request->route('warehouse'));
        $membership = TenantMembership::query()->findOrFail($request->validated('tenant_membership_id'));
        $assignWarehouseMembership->assign($context, $warehouseModel, $membership);

        return back()->with('success', 'Akses gudang anggota diperbarui.');
    }

    public function destroy(Request $request, TenantContext $context, AssignWarehouseMembership $assignWarehouseMembership): RedirectResponse
    {
        Gate::authorize('tenant.permission', 'inventory.warehouses.manage');
        $warehouseModel = Warehouse::query()->findOrFail($request->route('warehouse'));
        $membershipModel = TenantMembership::query()
            ->where('tenant_id', $context->tenantId())
            ->findOrFail($request->route('membership'));
        $assignWarehouseMembership->remove($context, $warehouseModel, $membershipModel);

        return back()->with('success', 'Akses gudang anggota dicabut.');
    }
}
