<?php

namespace App\Core\Tenancy\Actions;

use App\Core\Audit\Enums\TenantAuditEventName;
use App\Core\Audit\TenantAuditLogger;
use App\Core\Tenancy\Enums\TenantInvitationStatus;
use App\Core\Tenancy\TenantContext;
use App\Models\Core\Tenancy\Models\TenantInvitation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RevokeTenantInvitation
{
    public function handle(TenantContext $context, TenantInvitation $invitation): TenantInvitation
    {
        $tenant = $context->tenant();
        $actorMembership = $context->membership();

        if ($tenant->status !== 'active' || $actorMembership->status !== 'active') {
            throw new AuthorizationException('Only active tenant members in an active workspace may revoke invitations.');
        }

        if (! $context->allowsPermission('tenant.invitations.manage')) {
            throw new AuthorizationException('Missing permission to manage tenant invitations.');
        }

        if ($invitation->tenant_id !== $tenant->getKey()) {
            throw new AuthorizationException('Invitation does not belong to the active tenant.');
        }

        return DB::transaction(function () use ($context, $tenant, $actorMembership, $invitation): TenantInvitation {
            $locked = TenantInvitation::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($invitation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== TenantInvitationStatus::Pending) {
                throw ValidationException::withMessages([
                    'invitation' => 'Hanya undangan berstatus menunggu yang dapat dibatalkan.',
                ]);
            }

            $locked->forceFill([
                'status' => TenantInvitationStatus::Revoked,
                'revoked_at' => now(),
                'revoked_by_membership_id' => $actorMembership->getKey(),
            ])->save();

            app(TenantAuditLogger::class)->record(
                tenantId: (int) $tenant->getKey(),
                event: TenantAuditEventName::InvitationRevoked,
                subjectType: TenantInvitation::class,
                subjectId: (int) $locked->getKey(),
                actorUserId: (int) $context->user()->getKey(),
                actorMembershipId: (int) $actorMembership->getKey(),
                description: 'Undangan dibatalkan.',
                beforeValues: ['status' => TenantInvitationStatus::Pending->value],
                afterValues: ['status' => TenantInvitationStatus::Revoked->value],
            );

            return $locked;
        }, 3);
    }
}
