<?php

namespace App\Models\Modules\PointOfSales\Models;

use App\Concerns\BelongsToTenant;
use App\Models\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['tenant_id', 'sale_return_id', 'sale_item_id', 'product_id', 'quantity', 'subtotal_idr', 'discount_idr', 'tax_idr', 'refund_amount_idr', 'restocked'])]
class PosSaleReturnItem extends Model
{
    use BelongsToTenant, HasFactory;

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'subtotal_idr' => 'integer',
            'discount_idr' => 'integer',
            'tax_idr' => 'integer',
            'refund_amount_idr' => 'integer',
            'restocked' => 'boolean',
        ];
    }

    /** @return BelongsTo<PosSaleReturn, $this> */
    public function saleReturn(): BelongsTo
    {
        return $this->belongsTo(PosSaleReturn::class, 'sale_return_id');
    }

    /** @return BelongsTo<PosSaleItem, $this> */
    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(PosSaleItem::class, 'sale_item_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
