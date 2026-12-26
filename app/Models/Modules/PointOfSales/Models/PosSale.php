<?php

namespace App\Models\Modules\PointOfSales\Models;

use App\Concerns\BelongsToTenant;
use App\Models\Core\Organization\Models\Branch;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['tenant_id', 'register_id', 'shift_id', 'branch_id', 'warehouse_id', 'cashier_user_id', 'sale_number', 'idempotency_key', 'request_hash', 'status', 'subtotal_idr', 'discount_idr', 'tax_idr', 'total_idr', 'sold_at'])]
class PosSale extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return [
            'subtotal_idr' => 'integer',
            'discount_idr' => 'integer',
            'tax_idr' => 'integer',
            'total_idr' => 'integer',
            'sold_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<PosRegister, $this> */
    public function register(): BelongsTo
    {
        return $this->belongsTo(PosRegister::class, 'register_id');
    }

    /** @return BelongsTo<PosShift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(PosShift::class, 'shift_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<User, $this> */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_user_id');
    }

    /** @return HasMany<PosSaleItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PosSaleItem::class, 'sale_id');
    }

    /** @return HasMany<PosSalePayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(PosSalePayment::class, 'sale_id');
    }

    /** @return HasMany<PosSaleReturn, $this> */
    public function returns(): HasMany
    {
        return $this->hasMany(PosSaleReturn::class, 'sale_id');
    }
}
