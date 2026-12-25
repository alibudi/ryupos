<?php

namespace Database\Factories\Modules\Inventory\Models;

use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\Inventory\Models\InventoryUnit;
use App\Models\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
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
            'inventory_unit_id' => InventoryUnit::factory(),
            'name' => fake()->words(3, true),
            'sku' => strtoupper(fake()->unique()->bothify('SKU-####')),
            'barcode' => fake()->unique()->numerify('##########'),
            'purchase_price_idr' => fake()->numberBetween(1000, 100000),
            'selling_price_idr' => fake()->numberBetween(1000, 200000),
            'status' => 'active',
        ];
    }
}
