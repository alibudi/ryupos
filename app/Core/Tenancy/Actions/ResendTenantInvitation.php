<?php

namespace App\Core\Tenancy\Actions;

use App\Core\Audit\Enums\TenantAuditEventName;
use App\Core\Audit\TenantAuditLogger;
use App\Core\Tenancy\Enums\TenantInvitationStatus;
use App\Core\Tenancy\TenantContext;
use App\Models\Core\Tenancy\Models\TenantInvitation;
use App\Notifications\TenantInvitationNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class ResendTenantInvitation
{
    /**
     * @return array{invitation: TenantInvitation, raw_token: string}
     */
    public function handle(
        TenantContext $context,
        TenantInvitation $invitation,
        bool $dispatchNotification = true,
    ): array {
        $tenant = $context->tenant();

        if ($tenant->status !== 'active' || $context->membership()->status !== 'active') {
            throw new AuthorizationException('Only active tenant members in an active workspace may resend invitations.');
        }

        if (! $context->allowsPermission('tenant.invitations.manage')) {
            throw new AuthorizationException('Missing permission to manage tenant invitations.');
        }

        if ($invitation->tenant_id !== $tenant->getKey()) {
            throw new AuthorizationException('Invitation does not belong to the active tenant.');
        }

        $rawToken = bin2hex(random_bytes(32));
        $newTokenHash = hash('sha256', $rawToken);

        $updated = DB::transaction(function () use ($context, $tenant, $invitation, $newTokenHash): TenantInvitation {
            $locked = TenantInvitation::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($invitation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== TenantInvitationStatus::Pending) {
                throw ValidationException::withMessages([
                    'invitation' => 'Hanya undangan berstatus menunggu yang dapat dikirim ulang.',
                ]);
            }

            $previousResentCount = $locked->resent_count;
            $locked->forceFill([
                'token_hash' => $newTokenHash,
                'expires_at' => now()->addDays(CreateTenantInvitation::DEFAULT_EXPIRY_DAYS),
                'resent_at' => now(),
                'resent_count' => $locked->resent_count + 1,
            ])->save();

            app(TenantAuditLogger::class)->record(
                tenantId: (int) $tenant->getKey(),
                event: TenantAuditEventName::InvitationResent,
                subjectType: TenantInvitation::class,
                subjectId: (int) $locked->getKey(),
                actorUserId: (int) $context->user()->getKey(),
                actorMembershipId: (int) $context->membership()->getKey(),
                description: 'Undangan dikirim ulang dan token dirotasi.',
                beforeValues: ['resent_count' => $previousResentCount],
                afterValues: ['resent_count' => $locked->resent_count, 'status' => $locked->status->value],
            );

            return $locked;
        }, 3);

        $updated->load(['tenant:id,name,slug', 'role:id,name,slug,scope', 'branch:id,name,slug']);

        if ($dispatchNotification) {
            Notification::route('mail', $updated->email)->notify(new TenantInvitationNotification(
                tenantName: $updated->tenant->name,
                roleName: $updated->role->name,
                branchName: $updated->branch?->name,
                acceptUrl: route('invitations.accept.show', ['token' => $rawToken]),
                expiresAt: $updated->expires_at->toIso8601String(),
            ));
        }

        return [
            'invitation' => $updated,
            'raw_token' => $rawToken,
        ];
    }
}
