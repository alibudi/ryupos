<?php

namespace App\Models\Modules\Inventory\Models;

use App\Concerns\BelongsToTenant;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

#[Fillable(['tenant_id', 'warehouse_id', 'created_by_user_id', 'submitted_by_user_id', 'approved_by_user_id', 'rejected_by_user_id', 'document_number', 'type', 'status', 'reference', 'reason', 'rejection_reason', 'idempotency_key', 'request_hash', 'snapshot_at', 'submitted_at', 'approved_at', 'rejected_at', 'posted_at'])]
class InventoryControlDocument extends Model
{
    use BelongsToTenant;

    protected static function booted(): void
    {
        static::updating(function (self $document): void {
            if (in_array($document->getOriginal('status'), ['posted', 'rejected'], true)) {
                throw new LogicException('Posted or rejected inventory control documents are immutable.');
            }
        });

        static::deleting(function (self $document): void {
            if (in_array($document->status, ['posted', 'rejected'], true)) {
                throw new LogicException('Posted or rejected inventory control documents cannot be deleted.');
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'snapshot_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
            'rejected_at' => 'immutable_datetime',
            'posted_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return HasMany<InventoryControlItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(InventoryControlItem::class);
    }
}
