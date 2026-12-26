<?php

namespace App\Models\Modules\PointOfSales\Models;

use App\Concerns\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['tenant_id', 'shift_id', 'actor_user_id', 'kind', 'amount_idr', 'reason', 'idempotency_key', 'request_hash', 'recorded_at'])]
class PosCashMovement extends Model
{
    use BelongsToTenant, HasFactory;

    protected function casts(): array
    {
        return ['amount_idr' => 'integer', 'recorded_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<PosShift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(PosShift::class, 'shift_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
