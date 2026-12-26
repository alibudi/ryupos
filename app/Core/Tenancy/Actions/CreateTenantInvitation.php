<?php

namespace App\Core\Tenancy\Actions;

use App\Core\Audit\Enums\TenantAuditEventName;
use App\Core\Audit\TenantAuditLogger;
use App\Core\Tenancy\Enums\TenantInvitationStatus;
use App\Core\Tenancy\TenantContext;
use App\Models\Core\Authorization\Models\BranchRoleAssignment;
use App\Models\Core\Authorization\Models\TenantRole;
use App\Models\Core\Organization\Models\Branch;
use App\Models\Core\Tenancy\Models\TenantInvitation;
use App\Notifications\TenantInvitationNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateTenantInvitation
{
    public const int DEFAULT_EXPIRY_DAYS = 7;

    /**
     * @return array{invitation: TenantInvitation, raw_token: string}
     */
    public function handle(
        TenantContext $context,
        string $email,
        int $roleId,
        ?int $branchId = null,
        bool $dispatchNotification = true,
    ): array {
        $tenant = $context->tenant();
        $inviterMembership = $context->membership();

        if ($tenant->status !== 'active' || $inviterMembership->status !== 'active') {
            throw new AuthorizationException('Only active tenant members in an active workspace may create invitations.');
        }

        if (! $context->allowsPermission('tenant.invitations.manage')) {
            throw new AuthorizationException('Missing permission to manage tenant invitations.');
        }

        $normalizedEmail = Str::lower(trim($email));
        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);

        $invitation = DB::transaction(function () use (
            $context,
            $tenant,
            $inviterMembership,
            $normalizedEmail,
            $roleId,
            $branchId,
            $tokenHash,
        ): TenantInvitation {
            $role = TenantRole::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('status', 'active')
                ->whereKey($roleId)
                ->with('permissions:id,code,scope')
                ->lockForUpdate()
                ->first();

            if ($role === null) {
                throw ValidationException::withMessages(['role_id' => 'Role tidak ditemukan atau tidak aktif pada workspace ini.']);
            }

            if ($role->is_system && $role->scope === 'tenant' && $role->slug === 'owner') {
                throw new AuthorizationException('Protected system owner role cannot be granted via invitation.');
            }

            $branch = null;
            if ($role->scope === 'branch') {
                if ($branchId === null) {
                    throw ValidationException::withMessages(['branch_id' => 'Cabang wajib dipilih untuk role cabang.']);
                }

                $branch = Branch::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('status', 'active')
                    ->whereKey($branchId)
                    ->lockForUpdate()
                    ->first();

                if ($branch === null) {
                    throw ValidationException::withMessages(['branch_id' => 'Cabang tidak ditemukan atau tidak aktif pada workspace ini.']);
                }
            } elseif ($branchId !== null) {
                throw ValidationException::withMessages(['branch_id' => 'Role tenant tidak menggunakan pilihan cabang.']);
            }

            $this->assertDelegationAllowed($context, $role, $branch);

            $duplicateExists = TenantInvitation::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('email', $normalizedEmail)
                ->where('tenant_role_id', $role->getKey())
                ->when(
                    $branch === null,
                    fn ($query) => $query->whereNull('branch_id'),
                    fn ($query) => $query->where('branch_id', $branch->getKey()),
                )
                ->where('status', TenantInvitationStatus::Pending->value)
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->exists();

            if ($duplicateExists) {
                throw ValidationException::withMessages([
                    'email' => 'Undangan aktif untuk email dan role ini sudah ada.',
                ]);
            }

            $invitation = TenantInvitation::query()->create([
                'tenant_id' => $tenant->getKey(),
                'invited_by_membership_id' => $inviterMembership->getKey(),
                'role_scope' => $role->scope,
                'tenant_role_id' => $role->getKey(),
                'branch_id' => $branch?->getKey(),
                'email' => $normalizedEmail,
                'token_hash' => $tokenHash,
                'status' => TenantInvitationStatus::Pending,
                'expires_at' => now()->addDays(self::DEFAULT_EXPIRY_DAYS),
            ]);

            app(TenantAuditLogger::class)->record(
                tenantId: (int) $tenant->getKey(),
                event: TenantAuditEventName::InvitationCreated,
                subjectType: TenantInvitation::class,
                subjectId: (int) $invitation->getKey(),
                actorUserId: (int) $context->user()->getKey(),
                actorMembershipId: (int) $inviterMembership->getKey(),
                description: 'Undangan workspace baru dibuat.',
                afterValues: [
                    'email' => $invitation->email,
                    'status' => $invitation->status->value,
                    'role_scope' => $invitation->role_scope,
                    'tenant_role_id' => $invitation->tenant_role_id,
                    'branch_id' => $invitation->branch_id,
                ],
            );

            return $invitation;
        }, 3);

        $invitation->load(['tenant:id,name,slug', 'role:id,name,slug,scope', 'branch:id,name,slug']);

        if ($dispatchNotification) {
            Notification::route('mail', $invitation->email)->notify(new TenantInvitationNotification(
                tenantName: $invitation->tenant->name,
                roleName: $invitation->role->name,
                branchName: $invitation->branch?->name,
                acceptUrl: route('invitations.accept.show', ['token' => $rawToken]),
                expiresAt: $invitation->expires_at->toIso8601String(),
            ));
        }

        return [
            'invitation' => $invitation,
            'raw_token' => $rawToken,
        ];
    }

    private function assertDelegationAllowed(TenantContext $context, TenantRole $role, ?Branch $branch): void
    {
        if ($context->isActiveSystemOwner()) {
            return;
        }

        $targetPermissionCodes = $role->permissions->pluck('code')->all();
        if ($targetPermissionCodes === []) {
            return;
        }

        if ($role->scope === 'tenant') {
            $grantedCodes = $context->tenantRoleAssignments()
                ->flatMap(fn ($assignment) => $assignment->role?->permissions->pluck('code') ?? collect())
                ->unique()
                ->all();
        } else {
            if ($branch === null) {
                throw new AuthorizationException('Branch is required for branch-scoped role delegation.');
            }

            $grantedCodes = BranchRoleAssignment::query()
                ->where('tenant_id', $context->tenantId())
                ->where('tenant_membership_id', $context->membership()->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('role_scope', 'branch')
                ->whereHas('role', fn ($query) => $query->where('scope', 'branch')->where('status', 'active'))
                ->with('role.permissions:id,code')
                ->get()
                ->flatMap(fn (BranchRoleAssignment $assignment) => $assignment->role?->permissions->pluck('code') ?? collect())
                ->unique()
                ->all();
        }

        $missing = array_diff($targetPermissionCodes, $grantedCodes);
        if ($missing !== []) {
            throw new AuthorizationException('Inviter cannot delegate permissions they do not hold at the target scope.');
        }
    }
}
