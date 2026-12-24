<?php

namespace App\Models\Core\Authorization\Models;

use Database\Factories\PermissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['code', 'scope', 'name', 'description', 'module'])]
class Permission extends Model
{
    /** @use HasFactory<PermissionFactory> */
    use HasFactory;

    protected static function newFactory(): PermissionFactory
    {
        return PermissionFactory::new();
    }

    /** @return BelongsToMany<TenantRole, $this, TenantRolePermission> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(TenantRole::class, 'tenant_role_permissions', 'permission_id', 'tenant_role_id')
            ->using(TenantRolePermission::class)
            ->withPivot(['tenant_id', 'role_scope'])
            ->withTimestamps();
    }
}
