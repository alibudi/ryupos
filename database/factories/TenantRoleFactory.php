<?php

namespace Database\Factories;

use App\Models\Core\Authorization\Models\TenantRole;
use App\Models\Core\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TenantRole>
 */
class TenantRoleFactory extends Factory
{
    protected $model = TenantRole::class;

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
            'scope' => 'tenant',
            'status' => 'active',
            'description' => fake()->sentence(),
            'is_system' => false,
        ];
    }

    public function tenantScoped(): static
    {
        return $this->state(fn (array $attributes) => ['scope' => 'tenant']);
    }

    public function branchScoped(): static
    {
        return $this->state(fn (array $attributes) => ['scope' => 'branch']);
    }
}
