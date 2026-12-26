<?php

namespace App\Modules\PointOfSales\Actions;

use App\Core\Tenancy\TenantContext;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\PointOfSales\Models\PosCashMovement;
use App\Models\Modules\PointOfSales\Models\PosShift;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RecordPosCashMovement
{
    /** @param array{shift_id: int, kind: string, amount_idr: int, reason: string, idempotency_key: string} $data */
    public function handle(Tenant $tenant, User $actor, array $data): PosCashMovement
    {
        $context = app(TenantContext::class);
        abort_unless($context->belongsToUser($actor) && $context->tenantId() === $tenant->getKey(), 404);
        abort_if($context->branch() === null, 404);
        Gate::authorize('tenant.permission', 'pos.cash.movements.manage');

        $requestHash = hash('sha256', json_encode([
            'shift_id' => $data['shift_id'],
            'kind' => $data['kind'],
            'amount_idr' => $data['amount_idr'],
            'reason' => trim($data['reason']),
        ], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($tenant, $actor, $context, $data, $requestHash): PosCashMovement {
            Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();
            $existing = PosCashMovement::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();

            if ($existing !== null) {
                if (! hash_equals($existing->request_hash, $requestHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'Kunci ini telah dipakai untuk pergerakan kas yang berbeda.']);
                }

                return $existing;
            }

            $shift = PosShift::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($data['shift_id'])
                ->where('status', 'open')
                ->whereHas('register', fn ($query) => $query->where('branch_id', $context->branch()->getKey()))
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $shift->cashier_user_id !== (int) $actor->getKey()) {
                Gate::authorize('tenant.permission', 'pos.registers.manage');
            }

            $expectedCash = (int) $shift->expected_closing_cash_idr;
            if ($data['kind'] === 'cash_out' && $data['amount_idr'] > $expectedCash) {
                throw ValidationException::withMessages(['amount_idr' => 'Pengeluaran kas melebihi kas sistem pada shift.']);
            }
            if ($data['kind'] === 'cash_in' && $data['amount_idr'] > PHP_INT_MAX - $expectedCash) {
                throw ValidationException::withMessages(['amount_idr' => 'Saldo kas setelah pergerakan berada di luar rentang.']);
            }

            $movement = PosCashMovement::query()->create([
                'tenant_id' => $tenant->getKey(),
                'shift_id' => $shift->getKey(),
                'actor_user_id' => $actor->getKey(),
                'kind' => $data['kind'],
                'amount_idr' => $data['amount_idr'],
                'reason' => trim($data['reason']),
                'idempotency_key' => $data['idempotency_key'],
                'request_hash' => $requestHash,
                'recorded_at' => now(),
            ]);
            $delta = $data['kind'] === 'cash_in' ? $data['amount_idr'] : -$data['amount_idr'];
            $shift->forceFill(['expected_closing_cash_idr' => $expectedCash + $delta])->save();

            return $movement;
        }, 3);
    }
}
