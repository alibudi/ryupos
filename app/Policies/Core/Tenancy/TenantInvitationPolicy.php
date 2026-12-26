<?php

namespace App\Policies\Core\Tenancy;

use App\Core\Tenancy\TenantContext;
use App\Models\Core\Tenancy\Models\TenantInvitation;
use App\Models\User;

class TenantInvitationPolicy
{
    public function __construct(private TenantContext $context) {}

    public function viewAny(User $user): bool
    {
        return $this->canManage($user);
    }

    public function create(User $user): bool
    {
        return $this->canManage($user);
    }

    public function manage(User $user, TenantInvitation $invitation): bool
    {
        return $this->canManage($user)
            && $invitation->tenant_id === $this->context->tenantId();
    }

    private function canManage(User $user): bool
    {
        return $this->context->tenantId() !== null
            && ! $this->context->isPendingOnboarding()
            && $this->context->belongsToUser($user)
            && $this->context->tenant()->status === 'active'
            && $this->context->membership()->status === 'active'
            && $this->context->allowsPermission('tenant.invitations.manage');
    }
}
