<?php

namespace App\Models\Core\Authorization\Models;

use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Core\Tenancy\Models\TenantMembership;
use Database\Factories\TenantRoleAssignmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['tenant_id', 'tenant_membership_id', 'role_scope', 'tenant_role_id'])]
class TenantRoleAssignment extends Model
{
    /** @use HasFactory<TenantRoleAssignmentFactory> */
    use HasFactory;

    protected static function newFactory(): TenantRoleAssignmentFactory
    {
        return TenantRoleAssignmentFactory::new();
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<TenantMembership, $this> */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'tenant_membership_id');
    }

    /** @return BelongsTo<TenantRole, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(TenantRole::class, 'tenant_role_id');
    }
}
