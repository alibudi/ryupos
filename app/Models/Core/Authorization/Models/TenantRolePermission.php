<?php

namespace App\Models\Core\Authorization\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

#[Fillable(['tenant_id', 'role_scope', 'tenant_role_id', 'permission_id'])]
class TenantRolePermission extends Pivot
{
    protected $table = 'tenant_role_permissions';

    public $incrementing = false;

    /** @return BelongsTo<TenantRole, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(TenantRole::class, 'tenant_role_id');
    }

    /** @return BelongsTo<Permission, $this> */
    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class);
    }
}
