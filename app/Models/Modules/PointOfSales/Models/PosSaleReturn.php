<?php

namespace App\Models\Modules\PointOfSales\Models;

use App\Concerns\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['tenant_id', 'sale_id', 'actor_user_id', 'return_number', 'idempotency_key', 'request_hash', 'reason', 'refund_method', 'refund_amount_idr', 'refund_reference', 'returned_at'])]
class PosSaleReturn extends Model
{
    use BelongsToTenant, HasFactory;

    protected function casts(): array
    {
        return ['refund_amount_idr' => 'integer', 'returned_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<PosSale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(PosSale::class, 'sale_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /** @return HasMany<PosSaleReturnItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PosSaleReturnItem::class, 'sale_return_id');
    }
}
