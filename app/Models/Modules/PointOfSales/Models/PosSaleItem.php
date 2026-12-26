<?php

namespace App\Models\Modules\PointOfSales\Models;

use App\Concerns\BelongsToTenant;
use App\Models\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['tenant_id', 'sale_id', 'product_id', 'product_name_snapshot', 'sku_snapshot', 'quantity', 'unit_price_idr', 'discount_idr', 'tax_idr', 'tax_rate_basis_points', 'line_total_idr'])]
class PosSaleItem extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_price_idr' => 'integer',
            'discount_idr' => 'integer',
            'tax_idr' => 'integer',
            'tax_rate_basis_points' => 'integer',
            'line_total_idr' => 'integer',
        ];
    }

    /** @return BelongsTo<PosSale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(PosSale::class, 'sale_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasMany<PosSaleReturnItem, $this> */
    public function returns(): HasMany
    {
        return $this->hasMany(PosSaleReturnItem::class, 'sale_item_id');
    }
}
