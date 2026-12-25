<?php

namespace App\Models\Modules\Inventory\Models;

use App\Concerns\BelongsToTenant;
use App\Models\Core\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** @property string $quantity */
#[Fillable(['tenant_id', 'stock_document_id', 'product_id', 'quantity'])]
class StockDocumentItem extends Model
{
    use BelongsToTenant, HasFactory;

    protected static function booted(): void
    {
        static::updating(function (self $item): void {
            if ($item->document()->where('status', 'posted')->exists()) {
                throw new LogicException('Posted stock document items are immutable.');
            }
        });
        static::deleting(function (self $item): void {
            if ($item->document()->where('status', 'posted')->exists()) {
                throw new LogicException('Posted stock document items cannot be deleted.');
            }
        });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<StockDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(StockDocument::class, 'stock_document_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
