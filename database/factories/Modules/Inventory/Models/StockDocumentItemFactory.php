<?php

namespace Database\Factories\Modules\Inventory\Models;

use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\Inventory\Models\Product;
use App\Models\Modules\Inventory\Models\StockDocument;
use App\Models\Modules\Inventory\Models\StockDocumentItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockDocumentItem>
 */
class StockDocumentItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'stock_document_id' => StockDocument::factory(),
            'product_id' => Product::factory(),
            'quantity' => '1.000',
        ];
    }
}
