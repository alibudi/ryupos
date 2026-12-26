<?php

namespace App\Modules\PointOfSales\Actions;

use App\Core\Tenancy\TenantContext;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\PointOfSales\Models\PosRegister;
use App\Models\Modules\PointOfSales\Models\PosShift;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OpenRegisterShift
{
    public function handle(Tenant $tenant, User $cashier, int $registerId, int $openingCashIdr): PosShift
    {
        $context = app(TenantContext::class);

        abort_unless($context->belongsToUser($cashier) && $context->tenantId() === $tenant->getKey(), 404);
        abort_unless($context->branch() !== null, 404);

        return DB::transaction(function () use ($tenant, $cashier, $registerId, $openingCashIdr, $context): PosShift {
            Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();
            $register = PosRegister::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('branch_id', $context->branch()->getKey())
                ->whereKey($registerId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->firstOrFail();

            if (PosShift::query()->where('tenant_id', $tenant->getKey())
                ->where('register_id', $register->getKey())->where('status', 'open')->exists()) {
                throw ValidationException::withMessages(['register_id' => 'Register ini sudah memiliki shift aktif.']);
            }

            if (PosShift::query()->where('tenant_id', $tenant->getKey())
                ->where('cashier_user_id', $cashier->getKey())->where('status', 'open')->exists()) {
                throw ValidationException::withMessages(['register_id' => 'Kasir sudah memiliki shift aktif.']);
            }

            return PosShift::query()->create([
                'tenant_id' => $tenant->getKey(),
                'register_id' => $register->getKey(),
                'cashier_user_id' => $cashier->getKey(),
                'opening_cash_idr' => $openingCashIdr,
                'expected_closing_cash_idr' => $openingCashIdr,
                'status' => 'open',
                'opened_at' => now(),
            ]);
        }, 3);
    }
}
