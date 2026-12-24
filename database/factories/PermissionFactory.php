<?php

namespace Database\Factories;

use App\Models\Core\Authorization\Models\Permission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Permission>
 */
class PermissionFactory extends Factory
{
    protected $model = Permission::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->slug(3),
            'scope' => 'tenant',
            'name' => fake()->words(2, true),
            'description' => fake()->sentence(),
            'module' => 'core',
        ];
    }

    public function branchScoped(): static
    {
        return $this->state(fn (array $attributes) => ['scope' => 'branch']);
    }

    public function platformScoped(): static
    {
        return $this->state(fn (array $attributes) => ['scope' => 'platform']);
    }
}
