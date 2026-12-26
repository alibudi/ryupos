<?php

namespace App\Http\Controllers\Modules\PointOfSales;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\PointOfSales\StorePosCashMovementRequest;
use App\Modules\PointOfSales\Actions\RecordPosCashMovement;
use Illuminate\Http\RedirectResponse;

class PosCashMovementController extends Controller
{
    public function store(StorePosCashMovementRequest $request, TenantContext $context, RecordPosCashMovement $action): RedirectResponse
    {
        $action->handle($context->tenant(), $request->user(), $request->movementData());

        return to_route('tenant.branches.pos.shifts.index', [
            'tenant' => $context->tenant()->slug,
            'branch' => $context->branch()->slug,
        ])->with('success', 'Pergerakan kas berhasil dicatat.');
    }
}
