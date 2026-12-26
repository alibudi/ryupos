<?php

namespace Database\Factories\Modules\PointOfSales\Models;

use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\PointOfSales\Models\PosSale;
use App\Models\Modules\PointOfSales\Models\PosSaleReturn;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PosSaleReturn>
 */
class PosSaleReturnFactory extends Factory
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
            'sale_id' => 0,
            'actor_user_id' => User::factory(),
            'return_number' => 'RET-'.now()->format('Ymd').'-'.strtoupper(Str::random(10)),
            'idempotency_key' => (string) Str::uuid(),
            'request_hash' => hash('sha256', (string) Str::uuid()),
            'reason' => fake()->sentence(),
            'refund_method' => 'cash',
            'refund_amount_idr' => fake()->numberBetween(0, 100000),
            'returned_at' => now(),
        ];
    }

    public function forSale(PosSale $sale): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $sale->tenant_id,
            'sale_id' => $sale->getKey(),
        ]);
    }
}
