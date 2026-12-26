<?php

namespace App\Modules\PointOfSales\Actions;

use App\Core\Tenancy\TenantContext;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\Inventory\Models\OutletWarehouse;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Models\Modules\PointOfSales\Models\PosRegister;
use App\Models\User;
use App\Modules\Inventory\Services\WarehouseAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreatePosRegister
{
    /** @param array{code: string, name: string, warehouse_id: int} $data */
    public function handle(Tenant $tenant, User $actor, array $data): PosRegister
    {
        $context = app(TenantContext::class);
        abort_unless($context->belongsToUser($actor) && $context->tenantId() === $tenant->getKey(), 404);
        abort_unless($context->branch() !== null, 404);

        return DB::transaction(function () use ($tenant, $data, $context): PosRegister {
            $warehouse = Warehouse::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($data['warehouse_id'])
                ->where('status', 'active')
                ->firstOrFail();
            $mappingExists = OutletWarehouse::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('branch_id', $context->branch()->getKey())
                ->where('warehouse_id', $warehouse->getKey())
                ->exists();

            if (! $mappingExists || ! app(WarehouseAccess::class)->canAccess($context, $warehouse)) {
                abort(404);
            }

            if (PosRegister::query()->where('tenant_id', $tenant->getKey())
                ->where('branch_id', $context->branch()->getKey())
                ->where('code', $data['code'])->exists()) {
                throw ValidationException::withMessages(['code' => 'Kode register sudah digunakan di outlet ini.']);
            }

            return PosRegister::query()->create([
                'tenant_id' => $tenant->getKey(),
                'branch_id' => $context->branch()->getKey(),
                'warehouse_id' => $warehouse->getKey(),
                'code' => $data['code'],
                'name' => $data['name'],
                'status' => 'active',
            ]);
        });
    }
}
