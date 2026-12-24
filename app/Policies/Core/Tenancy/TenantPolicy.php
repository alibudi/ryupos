<?php

namespace App\Policies\Core\Tenancy;

use App\Core\Tenancy\TenantContext;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\User;

class TenantPolicy
{
    public function __construct(private TenantContext $context) {}

    public function view(User $user, Tenant $tenant): bool
    {
        return $this->context->tenantId() === $tenant->id
            && $tenant->status === 'active'
            && $this->context->belongsToUser($user);
    }
}
