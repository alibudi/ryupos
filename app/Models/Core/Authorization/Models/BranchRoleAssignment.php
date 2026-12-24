<?php

namespace App\Models\Core\Authorization\Models;

use App\Models\Core\Organization\Models\Branch;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Core\Tenancy\Models\TenantMembership;
use Database\Factories\BranchRoleAssignmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['tenant_id', 'tenant_membership_id', 'branch_id', 'role_scope', 'tenant_role_id'])]
class BranchRoleAssignment extends Model
{
    /** @use HasFactory<BranchRoleAssignmentFactory> */
    use HasFactory;

    protected static function newFactory(): BranchRoleAssignmentFactory
    {
        return BranchRoleAssignmentFactory::new();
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

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<TenantRole, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(TenantRole::class, 'tenant_role_id');
    }
}
