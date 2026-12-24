<?php

namespace App\Models\Core\Authorization\Models;

use App\Models\Core\Tenancy\Models\Tenant;
use Database\Factories\TenantRoleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['tenant_id', 'name', 'slug', 'scope', 'status', 'description', 'is_system'])]
class TenantRole extends Model
{
    /** @use HasFactory<TenantRoleFactory> */
    use HasFactory;

    protected static function newFactory(): TenantRoleFactory
    {
        return TenantRoleFactory::new();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsToMany<Permission, $this, TenantRolePermission> */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'tenant_role_permissions', 'tenant_role_id', 'permission_id')
            ->using(TenantRolePermission::class)
            ->withPivot(['tenant_id', 'role_scope'])
            ->withTimestamps();
    }

    /** @return HasMany<TenantRoleAssignment, $this> */
    public function tenantRoleAssignments(): HasMany
    {
        return $this->hasMany(TenantRoleAssignment::class, 'tenant_role_id');
    }

    /** @return HasMany<BranchRoleAssignment, $this> */
    public function branchRoleAssignments(): HasMany
    {
        return $this->hasMany(BranchRoleAssignment::class, 'tenant_role_id');
    }
}
