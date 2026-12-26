<?php

namespace App\Core\Tenancy;

use App\Models\Core\Authorization\Models\BranchRoleAssignment;
use App\Models\Core\Authorization\Models\TenantRoleAssignment;
use App\Models\Core\Organization\Models\Branch;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Core\Tenancy\Models\TenantMembership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class TenantContext
{
    private ?Tenant $tenant = null;

    private ?TenantMembership $membership = null;

    private ?User $authenticatedUser = null;

    private ?Branch $branch = null;

    private bool $pendingOnboarding = false;

    public function clear(): void
    {
        $this->tenant = null;
        $this->membership = null;
        $this->authenticatedUser = null;
        $this->branch = null;
        $this->pendingOnboarding = false;
    }

    public function clearBranch(): void
    {
        $this->branch = null;
    }

    public function resolveTenant(Tenant $tenant, TenantMembership $membership, User $authenticatedUser): void
    {
        $this->clear();

        if ($tenant->status !== 'active'
            || $membership->status !== 'active'
            || $membership->tenant_id !== $tenant->id
            || $membership->user_id !== $authenticatedUser->id
        ) {
            throw new AuthorizationException;
        }

        $this->tenant = $tenant;
        $this->membership = $membership;
        $this->authenticatedUser = $authenticatedUser;
        $this->pendingOnboarding = false;
    }

    public function resolvePendingTenant(Tenant $tenant, TenantMembership $membership, User $authenticatedUser): void
    {
        $this->clear();

        if ($tenant->status !== 'pending'
            || $membership->status !== 'active'
            || $membership->tenant_id !== $tenant->id
            || $membership->user_id !== $authenticatedUser->id
            || ! $authenticatedUser->hasVerifiedEmail()
        ) {
            throw new AuthorizationException;
        }

        $this->tenant = $tenant;
        $this->membership = $membership;
        $this->authenticatedUser = $authenticatedUser;
        $this->pendingOnboarding = true;

        if (! $this->isActiveSystemOwner()) {
            $this->clear();

            throw new AuthorizationException;
        }
    }

    public function isPendingOnboarding(): bool
    {
        return $this->pendingOnboarding;
    }

    public function isActiveSystemOwner(): bool
    {
        if ($this->tenant === null || $this->membership === null) {
            return false;
        }

        return TenantRoleAssignment::query()
            ->where('tenant_id', $this->tenant->id)
            ->where('tenant_membership_id', $this->membership->id)
            ->where('role_scope', 'tenant')
            ->whereHas('role', fn (Builder $query) => $query
                ->where('scope', 'tenant')
                ->where('slug', 'owner')
                ->where('status', 'active')
                ->where('is_system', true))
            ->exists();
    }

    public function resolveBranch(Branch $branch): void
    {
        $this->clearBranch();

        if ($this->tenant === null || $this->membership === null) {
            throw new LogicException('Tenant context must be resolved before a branch.');
        }

        if ($this->pendingOnboarding
            || $branch->tenant_id !== $this->tenant->id
            || $branch->status !== 'active'
            || ! $this->canAccessBranch($branch)
        ) {
            throw new AuthorizationException;
        }

        $this->branch = $branch;
    }

    public function tenant(): Tenant
    {
        return $this->tenant ?? throw new LogicException('No tenant is active for this request.');
    }

    public function membership(): TenantMembership
    {
        return $this->membership ?? throw new LogicException('No tenant membership is active for this request.');
    }

    public function user(): User
    {
        return $this->authenticatedUser ?? throw new LogicException('No authenticated tenant user is active for this request.');
    }

    public function branch(): ?Branch
    {
        return $this->branch;
    }

    public function tenantId(): ?int
    {
        return $this->tenant?->id;
    }

    public function belongsToUser(User $user): bool
    {
        return $this->authenticatedUser?->is($user) ?? false;
    }

    /** @return Collection<int, TenantRoleAssignment> */
    public function tenantRoleAssignments(): Collection
    {
        if ($this->tenant === null || $this->membership === null) {
            return new Collection;
        }

        return TenantRoleAssignment::query()
            ->where('tenant_id', $this->tenant->id)
            ->where('tenant_membership_id', $this->membership->id)
            ->where('role_scope', 'tenant')
            ->whereHas('role', fn (Builder $query) => $query->where('scope', 'tenant')->where('status', 'active'))
            ->with('role.permissions')
            ->get();
    }

    /** @return Collection<int, BranchRoleAssignment> */
    public function branchRoleAssignments(): Collection
    {
        if ($this->tenant === null || $this->membership === null || $this->branch === null) {
            return new Collection;
        }

        return BranchRoleAssignment::query()
            ->where('tenant_id', $this->tenant->id)
            ->where('tenant_membership_id', $this->membership->id)
            ->where('branch_id', $this->branch->id)
            ->where('role_scope', 'branch')
            ->whereHas('role', fn (Builder $query) => $query->where('scope', 'branch')->where('status', 'active'))
            ->with('role.permissions')
            ->get();
    }

    public function canAccessBranch(Branch $branch): bool
    {
        if ($this->tenant === null
            || $this->membership === null
            || $this->pendingOnboarding
            || $branch->tenant_id !== $this->tenant->id
            || $branch->status !== 'active'
        ) {
            return false;
        }

        return BranchRoleAssignment::query()
            ->where('tenant_id', $this->tenant->id)
            ->where('tenant_membership_id', $this->membership->id)
            ->where('branch_id', $branch->id)
            ->where('role_scope', 'branch')
            ->whereHas('role', fn (Builder $query) => $query->where('scope', 'branch')->where('status', 'active'))
            ->exists();
    }

    public function allowsPermission(string $permissionCode): bool
    {
        if ($this->tenant === null || $this->membership === null) {
            return false;
        }

        $hasTenantPermission = TenantRoleAssignment::query()
            ->where('tenant_id', $this->tenant->id)
            ->where('tenant_membership_id', $this->membership->id)
            ->where('role_scope', 'tenant')
            ->whereHas('role', fn (Builder $query) => $query
                ->where('scope', 'tenant')
                ->where('status', 'active')
                ->whereHas('permissions', fn (Builder $permissions) => $permissions
                    ->where('permissions.code', $permissionCode)
                    ->where('permissions.scope', 'tenant')))
            ->exists();

        if ($hasTenantPermission) {
            return true;
        }

        if ($this->branch === null) {
            return false;
        }

        return BranchRoleAssignment::query()
            ->where('tenant_id', $this->tenant->id)
            ->where('tenant_membership_id', $this->membership->id)
            ->where('branch_id', $this->branch->id)
            ->where('role_scope', 'branch')
            ->whereHas('role', fn (Builder $query) => $query
                ->where('scope', 'branch')
                ->where('status', 'active')
                ->whereHas('permissions', fn (Builder $permissions) => $permissions
                    ->where('permissions.code', $permissionCode)
                    ->where('permissions.scope', 'branch')))
            ->exists();
    }

    /** @param Builder<Model> $query
     * @return Builder<Model>
     */
    public function scope(Builder $query): Builder
    {
        if ($this->tenant === null) {
            return $query->whereNull($query->getModel()->qualifyColumn('tenant_id'));
        }

        return $query->where($query->getModel()->qualifyColumn('tenant_id'), $this->tenant->id);
    }

    public function owns(Model $model): bool
    {
        return $this->tenant !== null && (int) $model->getAttribute('tenant_id') === $this->tenant->id;
    }

    /** @return array{tenant: array{id: int, name: string, slug: string}, branch: array{id: int, name: string, slug: string, code: string}|null} */
    public function toArray(): array
    {
        $tenant = $this->tenant();
        $branch = $this->branch;

        return [
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
            ],
            'branch' => $branch === null ? null : [
                'id' => $branch->id,
                'name' => $branch->name,
                'slug' => $branch->slug,
                'code' => $branch->code,
            ],
        ];
    }
}
