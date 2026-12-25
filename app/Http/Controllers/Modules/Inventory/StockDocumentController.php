<?php

namespace App\Http\Controllers\Modules\Inventory;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Inventory\StoreStockDocumentRequest;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Actions\PostStockDocument;
use App\Modules\Inventory\Enums\StockDocumentType;
use Illuminate\Http\RedirectResponse;

class StockDocumentController extends Controller
{
    public function store(StoreStockDocumentRequest $request, TenantContext $context, PostStockDocument $postDocument): RedirectResponse
    {
        $data = $request->validated();
        $warehouse = Warehouse::query()->findOrFail($data['warehouse_id']);
        $postDocument->handle(
            $context->tenant(),
            $context->user(),
            $warehouse,
            StockDocumentType::from($data['type']),
            $data['items'],
            $data['idempotency_key'],
            $data['reference'] ?? null,
            $data['reason'] ?? null,
            $data['source_name'] ?? null,
        );

        return back()->with('success', 'Dokumen stok berhasil diposting.');
    }
}
