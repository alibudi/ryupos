<?php

namespace App\Models\Modules\Inventory\Models;

use App\Concerns\BelongsToTenant;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property string $type
 * @property string $status
 * @property string $document_number
 * @property string $idempotency_key
 * @property string $request_hash
 */
#[Fillable(['tenant_id', 'warehouse_id', 'actor_user_id', 'document_number', 'type', 'status', 'reference', 'source_name', 'reason', 'idempotency_key', 'request_hash', 'posted_at'])]
class StockDocument extends Model
{
    use BelongsToTenant, HasFactory;

    protected function casts(): array
    {
        return ['posted_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $document): void {
            if ($document->getOriginal('status') === 'posted') {
                throw new \LogicException('Posted stock documents are immutable.');
            }
        });
        static::deleting(function (self $document): void {
            if ($document->status === 'posted') {
                throw new \LogicException('Posted stock documents cannot be deleted.');
            }
        });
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
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /** @return HasMany<StockDocumentItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(StockDocumentItem::class);
    }
}
