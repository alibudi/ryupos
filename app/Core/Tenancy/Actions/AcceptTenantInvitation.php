<?php

namespace App\Core\Tenancy\Actions;

use App\Core\Audit\Enums\TenantAuditEventName;
use App\Core\Audit\TenantAuditLogger;
use App\Core\Tenancy\Enums\TenantInvitationStatus;
use App\Models\Core\Authorization\Models\BranchRoleAssignment;
use App\Models\Core\Authorization\Models\TenantRole;
use App\Models\Core\Authorization\Models\TenantRoleAssignment;
use App\Models\Core\Organization\Models\Branch;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Core\Tenancy\Models\TenantInvitation;
use App\Models\Core\Tenancy\Models\TenantMembership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AcceptTenantInvitation
{
    /**
     * @return array{invitation: TenantInvitation, tenant: Tenant, membership: TenantMembership, branch: Branch|null}
     */
    public function handle(User $user, string $rawToken): array
    {
        if (! $user->hasVerifiedEmail()) {
            throw new AuthorizationException('Email address must be verified before accepting an invitation.');
        }

        $trimmedToken = trim($rawToken);
        if ($trimmedToken === '' || strlen($trimmedToken) < 32) {
            throw ValidationException::withMessages(['token' => 'Undangan tidak valid atau telah kedaluwarsa.']);
        }

        $tokenHash = hash('sha256', $trimmedToken);
        $userEmail = Str::lower(trim($user->email));

        return DB::transaction(function () use ($user, $tokenHash, $userEmail): array {
            $invitation = TenantInvitation::query()
                ->where('token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if ($invitation === null || ! hash_equals($invitation->token_hash, $tokenHash)) {
                throw ValidationException::withMessages(['token' => 'Undangan tidak valid atau telah kedaluwarsa.']);
            }

            if ($invitation->status !== TenantInvitationStatus::Pending || $invitation->expires_at->isPast()) {
                throw ValidationException::withMessages(['token' => 'Undangan tidak valid atau telah kedaluwarsa.']);
            }

            if (! hash_equals($invitation->email, $userEmail)) {
                throw new AuthorizationException('Invitation email does not match the authenticated user.');
            }

            $tenant = Tenant::query()
                ->whereKey($invitation->tenant_id)
                ->lockForUpdate()
                ->first();

            if ($tenant === null || $tenant->status !== 'active') {
                throw ValidationException::withMessages(['token' => 'Workspace tidak sedang aktif.']);
            }

            $role = TenantRole::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('scope', $invitation->role_scope)
                ->where('status', 'active')
                ->whereKey($invitation->tenant_role_id)
                ->lockForUpdate()
                ->first();

            if ($role === null) {
                throw ValidationException::withMessages(['token' => 'Role yang ditugaskan sudah tidak tersedia.']);
            }

            $branch = null;
            if ($invitation->role_scope === 'branch') {
                $branch = Branch::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('status', 'active')
                    ->whereKey($invitation->branch_id)
                    ->lockForUpdate()
                    ->first();

                if ($branch === null) {
                    throw ValidationException::withMessages(['token' => 'Cabang yang ditugaskan sudah tidak aktif.']);
                }
            }

            $membership = TenantMembership::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $user->getKey())
                ->lockForUpdate()
                ->first();

            $membershipCreated = false;
            if ($membership === null) {
                $membership = TenantMembership::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'user_id' => $user->getKey(),
                    'status' => 'active',
                ]);
                $membershipCreated = true;
            } elseif ($membership->status !== 'active') {
                throw ValidationException::withMessages([
                    'token' => 'Keanggotaan Anda pada workspace ini sedang tidak aktif.',
                ]);
            }

            $audit = app(TenantAuditLogger::class);
            if ($membershipCreated) {
                $audit->record(
                    tenantId: (int) $tenant->getKey(),
                    event: TenantAuditEventName::MembershipCreated,
                    subjectType: TenantMembership::class,
                    subjectId: (int) $membership->getKey(),
                    actorUserId: (int) $user->getKey(),
                    actorMembershipId: (int) $membership->getKey(),
                    description: 'Membership baru dibuat melalui penerimaan undangan.',
                    afterValues: ['status' => 'active'],
                );
            }

            if ($role->scope === 'tenant') {
                $assignment = TenantRoleAssignment::query()->firstOrCreate([
                    'tenant_id' => $tenant->getKey(),
                    'tenant_membership_id' => $membership->getKey(),
                    'role_scope' => 'tenant',
                    'tenant_role_id' => $role->getKey(),
                ]);
                if ($assignment->wasRecentlyCreated) {
                    $audit->record(
                        tenantId: (int) $tenant->getKey(),
                        event: TenantAuditEventName::RoleAssignmentCreated,
                        subjectType: TenantRoleAssignment::class,
                        subjectId: (int) $assignment->getKey(),
                        actorUserId: (int) $user->getKey(),
                        actorMembershipId: (int) $membership->getKey(),
                        description: 'Role tenant diberikan melalui undangan.',
                        afterValues: ['tenant_role_id' => $role->getKey(), 'role_slug' => $role->slug],
                    );
                }
            } else {
                $assignment = BranchRoleAssignment::query()->firstOrCreate([
                    'tenant_id' => $tenant->getKey(),
                    'tenant_membership_id' => $membership->getKey(),
                    'branch_id' => $branch->getKey(),
                    'role_scope' => 'branch',
                    'tenant_role_id' => $role->getKey(),
                ]);
                if ($assignment->wasRecentlyCreated) {
                    $audit->record(
                        tenantId: (int) $tenant->getKey(),
                        event: TenantAuditEventName::BranchRoleAssignmentCreated,
                        subjectType: BranchRoleAssignment::class,
                        subjectId: (int) $assignment->getKey(),
                        actorUserId: (int) $user->getKey(),
                        actorMembershipId: (int) $membership->getKey(),
                        description: 'Role cabang diberikan melalui undangan.',
                        afterValues: ['branch_id' => $branch->getKey(), 'tenant_role_id' => $role->getKey(), 'role_slug' => $role->slug],
                    );
                }
            }

            $invitation->forceFill([
                'status' => TenantInvitationStatus::Accepted,
                'accepted_at' => now(),
                'accepted_by_user_id' => $user->getKey(),
            ])->save();

            $audit->record(
                tenantId: (int) $tenant->getKey(),
                event: TenantAuditEventName::InvitationAccepted,
                subjectType: TenantInvitation::class,
                subjectId: (int) $invitation->getKey(),
                actorUserId: (int) $user->getKey(),
                actorMembershipId: (int) $membership->getKey(),
                description: 'Undangan berhasil diterima.',
                beforeValues: ['status' => TenantInvitationStatus::Pending->value],
                afterValues: ['status' => TenantInvitationStatus::Accepted->value, 'role_scope' => $role->scope],
            );

            return [
                'invitation' => $invitation,
                'tenant' => $tenant,
                'membership' => $membership,
                'branch' => $branch,
            ];
        }, 3);
    }
}
