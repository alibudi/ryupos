<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Tenancy\TenantContext;
use App\Models\Core\Organization\Models\Branch;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\Inventory\Models\OutletWarehouse;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Models\Modules\Subscription\Models\Subscription;
use App\Modules\Subscription\Actions\RunWithinSubscriptionLimit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateWarehouse
{
    public function __construct(private RunWithinSubscriptionLimit $subscriptionLimits) {}

    public function handle(Tenant $tenant, Branch $branch, string $code, string $name, bool $isDefault): Warehouse
    {
        $context = app(TenantContext::class);

        if ($context->tenantId() !== $tenant->getKey() || $context->branch() === null || ! $context->branch()->is($branch)) {
            abort(404);
        }

        return $this->subscriptionLimits->handle(
            $tenant,
            'inventory.warehouses_limit',
            static fn (Subscription $subscription): int => Warehouse::query()->where('tenant_id', $tenant->getKey())->where('status', 'active')->count(),
            function () use ($tenant, $branch, $code, $name, $isDefault): Warehouse {
                return DB::transaction(function () use ($tenant, $branch, $code, $name, $isDefault): Warehouse {
                    $mappingQuery = OutletWarehouse::query()
                        ->where('tenant_id', $tenant->getKey())
                        ->where('branch_id', $branch->getKey());
                    $hasDefault = (clone $mappingQuery)->where('is_default', true)->exists();
                    $newWarehouse = Warehouse::query()->create([
                        'tenant_id' => $tenant->getKey(),
                        'code' => strtoupper($code),
                        'name' => $name,
                        'status' => 'active',
                    ]);

                    if ($isDefault && $hasDefault) {
                        (clone $mappingQuery)->where('is_default', true)->update(['is_default' => false]);
                    }

                    OutletWarehouse::query()->create([
                        'tenant_id' => $tenant->getKey(),
                        'branch_id' => $branch->getKey(),
                        'warehouse_id' => $newWarehouse->getKey(),
                        'is_default' => $isDefault || ! $hasDefault,
                    ]);

                    return $newWarehouse;
                }, 3);
            },
        );
    }

    public function setDefault(Tenant $tenant, Branch $branch, Warehouse $warehouse): void
    {
        $context = app(TenantContext::class);

        if ($context->tenantId() !== $tenant->getKey() || $context->branch() === null || ! $context->branch()->is($branch)) {
            abort(404);
        }

        DB::transaction(function () use ($tenant, $branch, $warehouse): void {
            Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();
            $mapping = OutletWarehouse::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('warehouse_id', $warehouse->getKey())
                ->lockForUpdate()
                ->first();

            if ($mapping === null) {
                throw ValidationException::withMessages(['warehouse' => 'Warehouse is not mapped to this outlet.']);
            }

            OutletWarehouse::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('is_default', true)
                ->update(['is_default' => false]);
            $mapping->forceFill(['is_default' => true])->save();
        }, 3);
    }
}
