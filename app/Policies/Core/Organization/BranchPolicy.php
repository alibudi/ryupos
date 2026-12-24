<?php

namespace App\Policies\Core\Organization;

use App\Core\Tenancy\TenantContext;
use App\Models\Core\Organization\Models\Branch;
use App\Models\User;

class BranchPolicy
{
    public function __construct(private TenantContext $context) {}

    public function view(User $user, Branch $branch): bool
    {
        return $this->context->tenantId() === $branch->tenant_id
            && $branch->status === 'active'
            && $this->context->belongsToUser($user)
            && $this->context->canAccessBranch($branch);
    }
}
