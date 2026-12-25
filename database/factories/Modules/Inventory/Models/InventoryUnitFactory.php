<?php

namespace Database\Factories\Modules\Inventory\Models;

use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\Inventory\Models\InventoryUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InventoryUnit>
 */
class InventoryUnitFactory extends Factory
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
            'code' => strtoupper(fake()->unique()->bothify('UNIT-##')),
            'name' => fake()->word(),
            'decimal_places' => 0,
            'status' => 'active',
        ];
    }
}
