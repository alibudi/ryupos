<?php

namespace App\Http\Controllers\Modules\PointOfSales;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\PointOfSales\ClosePosShiftRequest;
use App\Models\Modules\PointOfSales\Models\PosShift;
use App\Modules\PointOfSales\Actions\ClosePosShift;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PosShiftController extends Controller
{
    public function index(TenantContext $context): Response
    {
        Gate::authorize('tenant.permission', 'pos.read');
        $branch = $context->branch();
        abort_if($branch === null, 404);
        $shifts = PosShift::query()->with(['cashier:id,name', 'register:id,name'])
            ->where('tenant_id', $context->tenantId())
            ->whereHas('register', fn ($query) => $query->where('branch_id', $branch->getKey()))
            ->latest('opened_at')->paginate(25)->withQueryString()
            ->through(fn (PosShift $shift): array => [
                'id' => $shift->getKey(),
                'register' => $shift->register->name,
                'cashier' => $shift->cashier->name,
                'status' => $shift->status,
                'openingCashIdr' => $shift->opening_cash_idr,
                'expectedCashIdr' => $shift->expected_closing_cash_idr,
                'countedCashIdr' => $shift->counted_closing_cash_idr,
                'varianceIdr' => $shift->closing_variance_idr,
                'openedAt' => $shift->opened_at?->toIso8601String(),
                'closedAt' => $shift->closed_at?->toIso8601String(),
                'canClose' => $shift->status === 'open'
                    && ((int) $shift->cashier_user_id === (int) $context->user()->getKey()
                        || Gate::allows('tenant.permission', 'pos.registers.manage'))
                    && Gate::allows('tenant.permission', 'pos.shifts.close'),
            ]);

        return Inertia::render('pos/Shifts/Index', [
            'tenant' => ['slug' => $context->tenant()->slug],
            'branch' => ['slug' => $branch->slug],
            'shifts' => $shifts,
            'canManageCash' => Gate::allows('tenant.permission', 'pos.cash.movements.manage'),
        ]);
    }

    public function close(ClosePosShiftRequest $request, TenantContext $context, ClosePosShift $action): RedirectResponse
    {
        $action->handle(
            $context->tenant(),
            $request->user(),
            (int) $request->route('shift'),
            $request->countedCashIdr(),
        );

        return to_route('tenant.branches.pos.shifts.index', [
            'tenant' => $context->tenant()->slug,
            'branch' => $context->branch()->slug,
        ])->with('success', 'Shift ditutup dan selisih kas dicatat.');
    }
}
