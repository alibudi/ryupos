<?php

namespace App\Models\Modules\PointOfSales\Models;

use App\Concerns\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['tenant_id', 'register_id', 'cashier_user_id', 'opening_cash_idr', 'expected_closing_cash_idr', 'counted_closing_cash_idr', 'closed_by_user_id', 'closing_variance_idr', 'status', 'opened_at', 'closed_at'])]
class PosShift extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return [
            'opening_cash_idr' => 'integer',
            'expected_closing_cash_idr' => 'integer',
            'counted_closing_cash_idr' => 'integer',
            'closing_variance_idr' => 'integer',
            'opened_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<PosRegister, $this> */
    public function register(): BelongsTo
    {
        return $this->belongsTo(PosRegister::class, 'register_id');
    }

    /** @return BelongsTo<User, $this> */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_user_id');
    }

    /** @return HasMany<PosSale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(PosSale::class, 'shift_id');
    }

    /** @return HasMany<PosCashMovement, $this> */
    public function cashMovements(): HasMany
    {
        return $this->hasMany(PosCashMovement::class, 'shift_id');
    }
}
