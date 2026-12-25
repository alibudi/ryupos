<?php

namespace App\Models\Modules\Inventory\Models;

use App\Concerns\BelongsToTenant;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** @property string $quantity */
#[Fillable(['tenant_id', 'warehouse_id', 'product_id', 'stock_document_id', 'stock_document_item_id', 'actor_user_id', 'movement_type', 'direction', 'quantity', 'posted_at'])]
class InventoryMovement extends Model
{
    use BelongsToTenant, HasFactory;

    protected function casts(): array
    {
        return ['posted_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Posted inventory movements are immutable.'));
        static::deleting(fn (): never => throw new LogicException('Posted inventory movements cannot be deleted.'));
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

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<StockDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(StockDocument::class, 'stock_document_id');
    }

    /** @return BelongsTo<StockDocumentItem, $this> */
    public function documentItem(): BelongsTo
    {
        return $this->belongsTo(StockDocumentItem::class, 'stock_document_item_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
