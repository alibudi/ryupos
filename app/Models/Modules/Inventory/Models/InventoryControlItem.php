<?php

namespace App\Models\Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable(['tenant_id', 'inventory_control_document_id', 'product_id', 'snapshot_quantity', 'snapshot_movement_id', 'counted_quantity', 'adjustment_quantity'])]
class InventoryControlItem extends Model
{
    protected static function booted(): void
    {
        static::updating(function (self $item): void {
            if ($item->document()->whereIn('status', ['posted', 'rejected'])->exists()) {
                throw new LogicException('Posted or rejected inventory control items are immutable.');
            }
        });

        static::deleting(function (self $item): void {
            if ($item->document()->whereIn('status', ['posted', 'rejected'])->exists()) {
                throw new LogicException('Posted or rejected inventory control items cannot be deleted.');
            }
        });
    }

    /** @return BelongsTo<InventoryControlDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(InventoryControlDocument::class, 'inventory_control_document_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
