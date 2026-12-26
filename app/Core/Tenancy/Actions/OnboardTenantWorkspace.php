<?php

namespace App\Core\Tenancy\Actions;

use App\Core\Audit\Enums\TenantAuditEventName;
use App\Core\Audit\TenantAuditLogger;
use App\Core\Tenancy\Exceptions\OnboardingIdempotencyConflictException;
use App\Models\Core\Authorization\Models\BranchRoleAssignment;
use App\Models\Core\Authorization\Models\Permission;
use App\Models\Core\Authorization\Models\TenantRole;
use App\Models\Core\Authorization\Models\TenantRoleAssignment;
use App\Models\Core\Organization\Models\Branch;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Core\Tenancy\Models\TenantMembership;
use App\Models\Core\Tenancy\Models\TenantOnboardingRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class OnboardTenantWorkspace
{
    /** @var array<int, string> */
    private const array TENANT_OWNER_PERMISSIONS = [
        'subscription.billing.manage',
        'inventory.read',
        'inventory.products.manage',
        'inventory.warehouses.manage',
        'inventory.stocks.post',
        'inventory.adjustments.submit',
        'inventory.adjustments.approve',
        'inventory.opnames.submit',
        'inventory.opnames.approve',
        'inventory.transfers.manage',
        'inventory.reports.export',
        'inventory.dashboard.multi_outlet',
    ];

    /** @var array<int, string> */
    private const array OPTIONAL_TENANT_OWNER_PERMISSIONS = [
        'tenant.invitations.manage',
    ];

    /** @var array<int, string> */
    private const array BRANCH_OWNER_PERMISSIONS = [
        'dashboard.read',
        'pos.read',
        'pos.registers.manage',
        'pos.shifts.open',
        'pos.shifts.close',
        'pos.checkout',
        'pos.discounts.apply',
        'pos.returns.manage',
        'pos.cash.movements.manage',
        'pos.reports.read',
    ];

    /**
     * @return array{tenant: Tenant, branch: Branch, membership: TenantMembership, replayed: bool}
     */
    public function handle(
        User $actor,
        string $name,
        string $slug,
        string $branchName,
        string $branchCode,
        string $idempotencyKey,
    ): array {
        if (! $actor->hasVerifiedEmail()) {
            throw new AuthorizationException('Email address must be verified before creating a workspace.');
        }

        $normalizedName = trim($name);
        $normalizedSlug = Str::lower(trim($slug));
        $normalizedBranchName = trim($branchName);
        $normalizedBranchCode = Str::upper(trim($branchCode));
        $normalizedBranchSlug = Str::slug($normalizedBranchName);

        if ($normalizedBranchSlug === '') {
            $normalizedBranchSlug = Str::slug($normalizedBranchCode);
        }

        if ($normalizedBranchSlug === '') {
            $normalizedBranchSlug = 'cabang-utama';
        }

        $normalizedKey = trim($idempotencyKey);
        $requestHash = hash('sha256', json_encode([
            'name' => $normalizedName,
            'slug' => $normalizedSlug,
            'branch_name' => $normalizedBranchName,
            'branch_code' => $normalizedBranchCode,
        ], JSON_THROW_ON_ERROR));

        try {
            return DB::transaction(function () use (
                $actor,
                $normalizedName,
                $normalizedSlug,
                $normalizedBranchName,
                $normalizedBranchCode,
                $normalizedBranchSlug,
                $normalizedKey,
                $requestHash,
            ): array {
                $existing = TenantOnboardingRequest::query()
                    ->where('user_id', $actor->getKey())
                    ->where('idempotency_key', $normalizedKey)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    return $this->resolveExistingRequest($existing, $actor, $requestHash);
                }

                $tenant = Tenant::query()->create([
                    'name' => $normalizedName,
                    'slug' => $normalizedSlug,
                    'status' => 'pending',
                ]);

                $branch = Branch::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'name' => $normalizedBranchName,
                    'code' => $normalizedBranchCode,
                    'slug' => $normalizedBranchSlug,
                    'status' => 'active',
                ]);

                $membership = TenantMembership::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'user_id' => $actor->getKey(),
                    'status' => 'active',
                ]);

                $tenantOwnerRole = $this->resolveOrCreateSystemOwnerRole($tenant, 'tenant', self::TENANT_OWNER_PERMISSIONS);
                $branchOwnerRole = $this->resolveOrCreateSystemOwnerRole($tenant, 'branch', self::BRANCH_OWNER_PERMISSIONS);

                TenantRoleAssignment::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'tenant_membership_id' => $membership->getKey(),
                    'role_scope' => 'tenant',
                    'tenant_role_id' => $tenantOwnerRole->getKey(),
                ]);

                BranchRoleAssignment::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'tenant_membership_id' => $membership->getKey(),
                    'branch_id' => $branch->getKey(),
                    'role_scope' => 'branch',
                    'tenant_role_id' => $branchOwnerRole->getKey(),
                ]);

                TenantOnboardingRequest::query()->create([
                    'user_id' => $actor->getKey(),
                    'idempotency_key' => $normalizedKey,
                    'request_hash' => $requestHash,
                    'status' => 'completed',
                    'tenant_id' => $tenant->getKey(),
                    'branch_id' => $branch->getKey(),
                ]);

                $audit = app(TenantAuditLogger::class);
                $audit->record(
                    tenantId: (int) $tenant->getKey(),
                    event: TenantAuditEventName::OnboardingCompleted,
                    subjectType: Tenant::class,
                    subjectId: (int) $tenant->getKey(),
                    actorUserId: (int) $actor->getKey(),
                    actorMembershipId: (int) $membership->getKey(),
                    description: 'Workspace baru berhasil dibuat dengan status pending.',
                    afterValues: [
                        'tenant_slug' => $tenant->slug,
                        'tenant_status' => $tenant->status,
                        'branch_code' => $branch->code,
                    ],
                );
                $audit->record(
                    tenantId: (int) $tenant->getKey(),
                    event: TenantAuditEventName::OwnerCreated,
                    subjectType: TenantMembership::class,
                    subjectId: (int) $membership->getKey(),
                    actorUserId: (int) $actor->getKey(),
                    actorMembershipId: (int) $membership->getKey(),
                    description: 'Membership dan role sistem owner berhasil dibuat.',
                    afterValues: [
                        'membership_status' => $membership->status,
                        'tenant_role_slug' => $tenantOwnerRole->slug,
                        'branch_role_slug' => $branchOwnerRole->slug,
                    ],
                );

                return [
                    'tenant' => $tenant,
                    'branch' => $branch,
                    'membership' => $membership,
                    'replayed' => false,
                ];
            }, 3);
        } catch (QueryException $exception) {
            if ($this->isUniqueConstraintViolation($exception)) {
                $existing = TenantOnboardingRequest::query()
                    ->where('user_id', $actor->getKey())
                    ->where('idempotency_key', $normalizedKey)
                    ->first();

                if ($existing !== null) {
                    return $this->resolveExistingRequest($existing, $actor, $requestHash);
                }

                if (str_contains($exception->getMessage(), 'tenants_slug_unique')) {
                    throw ValidationException::withMessages([
                        'slug' => 'Slug workspace sudah digunakan. Pilih slug lain.',
                    ]);
                }
            }

            throw $exception;
        }
    }

    /**
     * @return array{tenant: Tenant, branch: Branch, membership: TenantMembership, replayed: bool}
     */
    private function resolveExistingRequest(TenantOnboardingRequest $existing, User $actor, string $requestHash): array
    {
        if (! hash_equals($existing->request_hash, $requestHash)) {
            throw new OnboardingIdempotencyConflictException;
        }

        if ($existing->status !== 'completed' || $existing->tenant_id === null || $existing->branch_id === null) {
            throw new OnboardingIdempotencyConflictException('Previous onboarding request did not complete.');
        }

        $tenant = Tenant::query()->findOrFail($existing->tenant_id);
        $branch = Branch::query()
            ->where('tenant_id', $tenant->getKey())
            ->findOrFail($existing->branch_id);
        $membership = TenantMembership::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->firstOrFail();

        return [
            'tenant' => $tenant,
            'branch' => $branch,
            'membership' => $membership,
            'replayed' => true,
        ];
    }

    /**
     * @param  array<int, string>  $permissionCodes
     */
    private function resolveOrCreateSystemOwnerRole(Tenant $tenant, string $scope, array $permissionCodes): TenantRole
    {
        $role = TenantRole::query()->firstOrCreate([
            'tenant_id' => $tenant->getKey(),
            'scope' => $scope,
            'slug' => 'owner',
        ], [
            'name' => $scope === 'tenant' ? 'Owner' : 'Owner Branch',
            'status' => 'active',
            'description' => $scope === 'tenant'
                ? 'Protected system owner role for tenant administration.'
                : 'Protected system owner role for branch operations.',
            'is_system' => true,
        ]);

        $permissions = Permission::query()
            ->where('scope', $scope)
            ->whereIn('code', $permissionCodes)
            ->get(['id', 'code']);

        $foundCodes = $permissions->pluck('code')->all();
        $missingCodes = array_diff($permissionCodes, $foundCodes);

        if ($missingCodes !== []) {
            throw new RuntimeException(
                sprintf('Missing required %s owner permissions: %s', $scope, implode(', ', $missingCodes))
            );
        }

        $syncPayload = [];
        foreach ($permissions as $permission) {
            $syncPayload[$permission->getKey()] = [
                'tenant_id' => $tenant->getKey(),
                'role_scope' => $scope,
            ];
        }

        if ($scope === 'tenant') {
            $optionalPermissions = Permission::query()
                ->where('scope', 'tenant')
                ->whereIn('code', self::OPTIONAL_TENANT_OWNER_PERMISSIONS)
                ->get(['id']);

            foreach ($optionalPermissions as $permission) {
                $syncPayload[$permission->getKey()] = [
                    'tenant_id' => $tenant->getKey(),
                    'role_scope' => 'tenant',
                ];
            }
        }

        $role->permissions()->syncWithoutDetaching($syncPayload);

        return $role;
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? null;
        $driverCode = $exception->errorInfo[1] ?? null;

        return $sqlState === '23000' && (int) $driverCode === 1062;
    }
}
