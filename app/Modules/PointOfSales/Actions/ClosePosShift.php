<?php

namespace App\Modules\PointOfSales\Actions;

use App\Core\Tenancy\TenantContext;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\PointOfSales\Models\PosShift;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ClosePosShift
{
    public function handle(Tenant $tenant, User $actor, int $shiftId, int $countedCashIdr): PosShift
    {
        $context = app(TenantContext::class);
        abort_unless($context->belongsToUser($actor) && $context->tenantId() === $tenant->getKey(), 404);
        abort_if($context->branch() === null, 404);
        Gate::authorize('tenant.permission', 'pos.shifts.close');

        return DB::transaction(function () use ($tenant, $actor, $context, $shiftId, $countedCashIdr): PosShift {
            Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();
            $shift = PosShift::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($shiftId)
                ->whereHas('register', fn ($query) => $query->where('branch_id', $context->branch()->getKey()))
                ->lockForUpdate()
                ->firstOrFail();

            if ($shift->status !== 'open') {
                throw ValidationException::withMessages(['shift' => 'Shift ini sudah ditutup.']);
            }

            if ((int) $shift->cashier_user_id !== (int) $actor->getKey()) {
                Gate::authorize('tenant.permission', 'pos.registers.manage');
            }

            $shift->forceFill([
                'counted_closing_cash_idr' => $countedCashIdr,
                'closed_by_user_id' => $actor->getKey(),
                'closing_variance_idr' => $countedCashIdr - $shift->expected_closing_cash_idr,
                'status' => 'closed',
                'closed_at' => now(),
            ])->save();

            return $shift->fresh(['cashier', 'register']);
        }, 3);
    }
}
