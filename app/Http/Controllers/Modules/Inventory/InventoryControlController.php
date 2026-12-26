<?php

namespace App\Http\Controllers\Modules\Inventory;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Inventory\RejectInventoryControlDocumentRequest;
use App\Http\Requests\Modules\Inventory\StartStockOpnameRequest;
use App\Http\Requests\Modules\Inventory\StoreInventoryAdjustmentRequest;
use App\Http\Requests\Modules\Inventory\SubmitStockOpnameCountsRequest;
use App\Models\Modules\Inventory\Models\InventoryControlDocument;
use App\Models\Modules\Inventory\Models\InventoryWorkflowEvent;
use App\Models\Modules\Inventory\Models\Product;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Actions\ApproveInventoryControlDocument;
use App\Modules\Inventory\Actions\RejectInventoryControlDocument;
use App\Modules\Inventory\Actions\StartStockOpname;
use App\Modules\Inventory\Actions\SubmitInventoryAdjustment;
use App\Modules\Inventory\Actions\SubmitStockOpnameCounts;
use App\Modules\Inventory\Services\WarehouseAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InventoryControlController extends Controller
{
    public function index(TenantContext $context, WarehouseAccess $warehouseAccess): Response
    {
        Gate::authorize('tenant.permission', 'inventory.read');
        $branch = $context->branch();
        abort_if($branch === null, 404);
        $warehouseIds = $warehouseAccess->idsForBranch($context, $branch);
        $documents = InventoryControlDocument::query()
            ->whereIn('warehouse_id', $warehouseIds)
            ->latest('id')
            ->limit(100)
            ->get();

        return Inertia::render('inventory/Controls/Index', [
            'tenant' => ['slug' => $context->tenant()->slug],
            'branch' => ['slug' => $branch->slug],
            'warehouses' => Warehouse::query()->whereIn('id', $warehouseIds)->where('status', 'active')->get(['id', 'name']),
            'products' => Product::query()->where('status', 'active')->orderBy('name')->get(['id', 'name', 'sku']),
            'permissions' => [
                'submitAdjustments' => $context->allowsPermission('inventory.adjustments.submit'),
                'approveAdjustments' => $context->allowsPermission('inventory.adjustments.approve'),
                'submitOpnames' => $context->allowsPermission('inventory.opnames.submit'),
                'approveOpnames' => $context->allowsPermission('inventory.opnames.approve'),
            ],
            'documents' => $documents
                ->with(['warehouse:id,name', 'creator:id,name', 'items.product:id,name,sku'])
                ->map(fn (InventoryControlDocument $document): array => [
                    'id' => $document->getKey(),
                    'number' => $document->document_number,
                    'type' => $document->type,
                    'status' => $document->status,
                    'warehouse' => $document->warehouse->name,
                    'createdBy' => $document->creator->name,
                    'reason' => $document->reason,
                    'items' => $document->items->map(fn ($item): array => [
                        'productId' => $item->product_id,
                        'product' => $item->product->name,
                        'sku' => $item->product->sku,
                        'snapshotQuantity' => $item->snapshot_quantity,
                        'countedQuantity' => $item->counted_quantity,
                        'adjustmentQuantity' => $item->adjustment_quantity,
                    ]),
                    'submittedByUserId' => $document->submitted_by_user_id,
                    'events' => InventoryWorkflowEvent::query()
                        ->with('actor:id,name')
                        ->where('subject_type', $document->type)
                        ->where('subject_id', $document->getKey())
                        ->orderBy('id')
                        ->get()
                        ->map(fn (InventoryWorkflowEvent $event): array => [
                            'type' => $event->event_type,
                            'actor' => $event->actor->name,
                            'reason' => $event->reason,
                            'createdAt' => $event->created_at?->toDateTimeString(),
                        ]),
                ]),
        ]);
    }

    public function storeAdjustment(StoreInventoryAdjustmentRequest $request, TenantContext $context, SubmitInventoryAdjustment $submit): RedirectResponse
    {
        $data = $request->validated();
        $submit->handle(
            $context,
            Warehouse::query()->findOrFail($data['warehouse_id']),
            $data['items'],
            $data['reason'],
            $data['idempotency_key'],
            $data['reference'] ?? null,
        );

        return back()->with('success', 'Adjustment diajukan untuk persetujuan.');
    }

    public function startOpname(StartStockOpnameRequest $request, TenantContext $context, StartStockOpname $start): RedirectResponse
    {
        $data = $request->validated();
        $document = $start->handle($context, Warehouse::query()->findOrFail($data['warehouse_id']), $data['idempotency_key'], $data['reason']);

        return back()->with('success', 'Snapshot opname '.$document->document_number.' berhasil dibuat.');
    }

    public function submitOpname(SubmitStockOpnameCountsRequest $request, TenantContext $context, SubmitStockOpnameCounts $submit): RedirectResponse
    {
        $document = InventoryControlDocument::query()->where('tenant_id', $context->tenantId())->findOrFail($request->route('document'));
        $submit->handle($context, $document, $request->validated('items'));

        return back()->with('success', 'Hasil hitung opname diajukan untuk persetujuan.');
    }

    public function approve(Request $request, TenantContext $context, ApproveInventoryControlDocument $approve): RedirectResponse
    {
        $document = InventoryControlDocument::query()->where('tenant_id', $context->tenantId())->findOrFail($request->route('document'));
        $approve->handle($context, $document);

        return back()->with('success', 'Dokumen disetujui dan adjustment stok sudah diposting.');
    }

    public function reject(RejectInventoryControlDocumentRequest $request, TenantContext $context, RejectInventoryControlDocument $reject): RedirectResponse
    {
        $document = InventoryControlDocument::query()->where('tenant_id', $context->tenantId())->findOrFail($request->route('document'));
        $reject->handle($context, $document, $request->validated('reason'));

        return back()->with('success', 'Dokumen ditolak.');
    }
}
