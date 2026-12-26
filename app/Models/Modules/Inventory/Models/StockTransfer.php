<?php

namespace App\Models\Modules\Inventory\Models;

use App\Concerns\BelongsToTenant;
use App\Models\Core\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

#[Fillable(['tenant_id', 'source_warehouse_id', 'destination_warehouse_id', 'created_by_user_id', 'approved_by_user_id', 'rejected_by_user_id', 'dispatched_by_user_id', 'received_by_user_id', 'transfer_number', 'status', 'reference', 'reason', 'rejection_reason', 'idempotency_key', 'request_hash', 'submitted_at', 'approved_at', 'rejected_at', 'dispatched_at', 'received_at'])]
class StockTransfer extends Model
{
    use BelongsToTenant;

    protected static function booted(): void
    {
        static::updating(function (self $transfer): void {
            if (in_array($transfer->getOriginal('status'), ['received', 'rejected'], true)) {
                throw new LogicException('Received or rejected stock transfers are immutable.');
            }
        });

        static::deleting(function (self $transfer): void {
            if (in_array($transfer->status, ['received', 'rejected'], true)) {
                throw new LogicException('Received or rejected stock transfers cannot be deleted.');
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'submitted_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
            'rejected_at' => 'immutable_datetime',
            'dispatched_at' => 'immutable_datetime',
            'received_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function sourceWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'source_warehouse_id');
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function destinationWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'destination_warehouse_id');
    }

    /** @return HasMany<StockTransferItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(StockTransferItem::class);
    }
}
