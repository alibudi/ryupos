<?php

namespace Database\Factories;

use App\Models\Core\Authorization\Models\TenantRole;
use App\Models\Core\Authorization\Models\TenantRoleAssignment;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Core\Tenancy\Models\TenantMembership;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TenantRoleAssignment>
 */
class TenantRoleAssignmentFactory extends Factory
{
    protected $model = TenantRoleAssignment::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'tenant_membership_id' => function (array $attributes): int {
                return TenantMembership::factory()->create([
                    'tenant_id' => $attributes['tenant_id'],
                ])->getKey();
            },
            'role_scope' => 'tenant',
            'tenant_role_id' => function (array $attributes): int {
                return TenantRole::factory()->tenantScoped()->create([
                    'tenant_id' => $attributes['tenant_id'],
                ])->getKey();
            },
        ];
    }
}
