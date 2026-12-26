<?php

namespace App\Http\Controllers\Modules\Inventory;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Inventory\RejectStockTransferRequest;
use App\Http\Requests\Modules\Inventory\StoreStockTransferRequest;
use App\Models\Modules\Inventory\Models\InventoryWorkflowEvent;
use App\Models\Modules\Inventory\Models\Product;
use App\Models\Modules\Inventory\Models\StockTransfer;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Actions\DispatchStockTransfer;
use App\Modules\Inventory\Actions\ReceiveStockTransfer;
use App\Modules\Inventory\Actions\RejectStockTransfer;
use App\Modules\Inventory\Actions\SubmitStockTransfer;
use App\Modules\Inventory\Services\WarehouseAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StockTransferController extends Controller
{
    public function index(TenantContext $context, WarehouseAccess $warehouseAccess): Response
    {
        Gate::authorize('tenant.permission', 'inventory.read');
        $branch = $context->branch();
        abort_if($branch === null, 404);
        $warehouseIds = $warehouseAccess->idsForBranch($context, $branch);

        return Inertia::render('inventory/Transfers/Index', [
            'tenant' => ['slug' => $context->tenant()->slug],
            'branch' => ['slug' => $branch->slug],
            'canManageTransfers' => $context->allowsPermission('inventory.transfers.manage'),
            'warehouses' => Warehouse::query()->whereIn('id', $warehouseIds)->where('status', 'active')->get(['id', 'name']),
            'products' => Product::query()->where('status', 'active')->orderBy('name')->get(['id', 'name', 'sku']),
            'transfers' => StockTransfer::query()
                ->with(['sourceWarehouse:id,name', 'destinationWarehouse:id,name', 'items.product:id,name,sku'])
                ->where(fn ($query) => $query->whereIn('source_warehouse_id', $warehouseIds)->orWhereIn('destination_warehouse_id', $warehouseIds))
                ->latest('id')
                ->limit(100)
                ->get()
                ->map(fn (StockTransfer $transfer): array => [
                    'id' => $transfer->getKey(),
                    'number' => $transfer->transfer_number,
                    'status' => $transfer->status,
                    'source' => $transfer->sourceWarehouse->name,
                    'destination' => $transfer->destinationWarehouse->name,
                    'reason' => $transfer->reason,
                    'rejectionReason' => $transfer->rejection_reason,
                    'events' => InventoryWorkflowEvent::query()
                        ->with('actor:id,name')
                        ->where('subject_type', 'transfer')
                        ->where('subject_id', $transfer->getKey())
                        ->orderBy('id')
                        ->get()
                        ->map(fn (InventoryWorkflowEvent $event): array => [
                            'type' => $event->event_type,
                            'actor' => $event->actor->name,
                            'reason' => $event->reason,
                            'createdAt' => $event->created_at?->toDateTimeString(),
                        ]),
                    'items' => $transfer->items->map(fn ($item): array => [
                        'product' => $item->product->name,
                        'sku' => $item->product->sku,
                        'quantity' => $item->quantity,
                    ]),
                ]),
        ]);
    }

    public function store(StoreStockTransferRequest $request, TenantContext $context, SubmitStockTransfer $submit): RedirectResponse
    {
        $data = $request->validated();
        $transfer = $submit->handle(
            $context,
            Warehouse::query()->findOrFail($data['source_warehouse_id']),
            Warehouse::query()->findOrFail($data['destination_warehouse_id']),
            $data['items'],
            $data['reason'],
            $data['idempotency_key'],
            $data['reference'] ?? null,
        );

        return back()->with('success', 'Transfer '.$transfer->transfer_number.' diajukan untuk persetujuan.');
    }

    public function dispatch(Request $request, TenantContext $context, DispatchStockTransfer $dispatch): RedirectResponse
    {
        $transfer = StockTransfer::query()->where('tenant_id', $context->tenantId())->findOrFail($request->route('transfer'));
        $dispatch->handle($context, $transfer);

        return back()->with('success', 'Transfer disetujui dan dikirim.');
    }

    public function receive(Request $request, TenantContext $context, ReceiveStockTransfer $receive): RedirectResponse
    {
        $transfer = StockTransfer::query()->where('tenant_id', $context->tenantId())->findOrFail($request->route('transfer'));
        $receive->handle($context, $transfer);

        return back()->with('success', 'Transfer diterima dan stok tujuan sudah diperbarui.');
    }

    public function reject(RejectStockTransferRequest $request, TenantContext $context, RejectStockTransfer $reject): RedirectResponse
    {
        $transfer = StockTransfer::query()->where('tenant_id', $context->tenantId())->findOrFail($request->route('transfer'));
        $reject->handle($context, $transfer, $request->validated('reason'));

        return back()->with('success', 'Transfer ditolak.');
    }
}
