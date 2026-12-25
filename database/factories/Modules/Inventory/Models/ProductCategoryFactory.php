<?php

namespace Database\Factories\Modules\Inventory\Models;

use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\Inventory\Models\ProductCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductCategory>
 */
class ProductCategoryFactory extends Factory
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
            'name' => fake()->words(2, true),
            'slug' => fake()->unique()->slug(2),
            'status' => 'active',
        ];
    }
}
