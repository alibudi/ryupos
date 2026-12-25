<?php

namespace App\Http\Controllers\Modules\Inventory;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Inventory\StoreWarehouseRequest;
use App\Http\Requests\Modules\Inventory\UpdateWarehouseRequest;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Actions\ArchiveWarehouse;
use App\Modules\Inventory\Actions\CreateWarehouse;
use App\Modules\Subscription\Exceptions\SubscriptionLimitExceeded;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class WarehouseController extends Controller
{
    public function update(UpdateWarehouseRequest $request): RedirectResponse
    {
        $record = Warehouse::query()->findOrFail($request->route('warehouse'));
        $record->update($request->validated());

        return back()->with('success', 'Gudang diperbarui.');
    }

    public function archive(Request $request, ArchiveWarehouse $archiveWarehouse): RedirectResponse
    {
        Gate::authorize('tenant.permission', 'inventory.warehouses.manage');
        $archiveWarehouse->handle(app(TenantContext::class), Warehouse::query()->findOrFail($request->route('warehouse')));

        return back()->with('success', 'Gudang dinonaktifkan dan histori tetap tersimpan.');
    }

    public function store(StoreWarehouseRequest $request, TenantContext $context, CreateWarehouse $createWarehouse): RedirectResponse
    {
        $branch = $context->branch();
        abort_if($branch === null, 404);
        $data = $request->validated();

        try {
            $createWarehouse->handle(
                $context->tenant(),
                $branch,
                $data['code'],
                $data['name'],
                (bool) ($data['is_default'] ?? false),
            );
        } catch (SubscriptionLimitExceeded) {
            throw ValidationException::withMessages(['subscription' => 'Batas jumlah gudang pada paket aktif telah tercapai.']);
        }

        return back()->with('success', 'Gudang berhasil ditambahkan.');
    }

    public function setDefault(Request $request, TenantContext $context, CreateWarehouse $createWarehouse): RedirectResponse
    {
        Gate::authorize('tenant.permission', 'inventory.warehouses.manage');
        $branch = $context->branch();
        abort_if($branch === null, 404);
        $warehouse = Warehouse::query()->findOrFail($request->route('warehouse'));
        $createWarehouse->setDefault($context->tenant(), $branch, $warehouse);

        return back()->with('success', 'Gudang utama outlet diperbarui.');
    }
}
