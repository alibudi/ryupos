<?php

namespace Database\Factories\Modules\Inventory\Models;

use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\Inventory\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Warehouse>
 */
class WarehouseFactory extends Factory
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
            'code' => strtoupper(fake()->unique()->bothify('WH-####')),
            'name' => fake()->city().' Warehouse',
            'status' => 'active',
        ];
    }
}
