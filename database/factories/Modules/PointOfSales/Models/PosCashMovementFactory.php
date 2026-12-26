<?php

namespace Database\Factories\Modules\PointOfSales\Models;

use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\PointOfSales\Models\PosCashMovement;
use App\Models\Modules\PointOfSales\Models\PosShift;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PosCashMovement>
 */
class PosCashMovementFactory extends Factory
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
            'shift_id' => 0,
            'actor_user_id' => User::factory(),
            'kind' => 'cash_in',
            'amount_idr' => fake()->numberBetween(1, 100000),
            'reason' => fake()->sentence(),
            'idempotency_key' => (string) Str::uuid(),
            'request_hash' => hash('sha256', (string) Str::uuid()),
            'recorded_at' => now(),
        ];
    }

    public function forShift(PosShift $shift): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $shift->tenant_id,
            'shift_id' => $shift->getKey(),
        ]);
    }
}
