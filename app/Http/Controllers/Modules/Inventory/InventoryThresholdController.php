<?php

namespace App\Http\Controllers\Modules\Inventory;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Inventory\StoreInventoryThresholdRequest;
use App\Models\Modules\Inventory\Models\InventoryThreshold;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\WarehouseAccess;
use Illuminate\Http\RedirectResponse;

class InventoryThresholdController extends Controller
{
    public function store(StoreInventoryThresholdRequest $request, TenantContext $context, WarehouseAccess $warehouseAccess): RedirectResponse
    {
        $data = $request->validated();
        abort_unless($warehouseAccess->canAccess($context, Warehouse::query()->findOrFail($data['warehouse_id'])), 404);
        InventoryThreshold::query()->updateOrCreate(
            [
                'tenant_id' => $context->tenantId(),
                'warehouse_id' => $data['warehouse_id'],
                'product_id' => $data['product_id'],
            ],
            ['minimum_quantity' => $data['minimum_quantity']],
        );

        return back()->with('success', 'Batas stok minimum disimpan.');
    }
}
