<?php

namespace App\Http\Controllers\Modules\PointOfSales;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\PointOfSales\StoreSaleReturnRequest;
use App\Modules\PointOfSales\Actions\CreateSaleReturn;
use Illuminate\Http\RedirectResponse;

class SaleReturnController extends Controller
{
    public function store(StoreSaleReturnRequest $request, TenantContext $context, CreateSaleReturn $action): RedirectResponse
    {
        $saleReturn = $action->handle($context->tenant(), $request->user(), $request->saleReturnData());

        return to_route('tenant.branches.pos.sales.show', [
            'tenant' => $context->tenant()->slug,
            'branch' => $context->branch()->slug,
            'sale' => $saleReturn->sale_id,
        ])->with('success', 'Retur dan refund berhasil dicatat.');
    }
}
