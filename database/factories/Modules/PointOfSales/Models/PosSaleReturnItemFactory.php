<?php

namespace Database\Factories\Modules\PointOfSales\Models;

use App\Models\Modules\PointOfSales\Models\PosSaleItem;
use App\Models\Modules\PointOfSales\Models\PosSaleReturn;
use App\Models\Modules\PointOfSales\Models\PosSaleReturnItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PosSaleReturnItem>
 */
class PosSaleReturnItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => 0,
            'sale_return_id' => 0,
            'sale_item_id' => 0,
            'product_id' => 0,
            'quantity' => '1.000',
            'subtotal_idr' => 1000,
            'discount_idr' => 0,
            'tax_idr' => 0,
            'refund_amount_idr' => 1000,
            'restocked' => false,
        ];
    }

    public function forSaleReturn(PosSaleReturn $saleReturn): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $saleReturn->tenant_id,
            'sale_return_id' => $saleReturn->getKey(),
        ]);
    }

    public function forSaleItem(PosSaleItem $saleItem): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $saleItem->tenant_id,
            'sale_item_id' => $saleItem->getKey(),
            'product_id' => $saleItem->product_id,
        ]);
    }
}
