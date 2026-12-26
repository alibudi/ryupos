<?php

namespace App\Models\Core\Tenancy\Models;

use App\Core\Tenancy\Enums\TenantInvitationStatus;
use App\Models\Core\Authorization\Models\TenantRole;
use App\Models\Core\Organization\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $invited_by_membership_id
 * @property string $role_scope
 * @property int $tenant_role_id
 * @property int|null $branch_id
 * @property string $email
 * @property string $token_hash
 * @property TenantInvitationStatus $status
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 * @property int|null $accepted_by_user_id
 * @property Carbon|null $revoked_at
 * @property int|null $revoked_by_membership_id
 * @property Carbon|null $resent_at
 * @property int $resent_count
 */
#[Fillable([
    'tenant_id',
    'invited_by_membership_id',
    'role_scope',
    'tenant_role_id',
    'branch_id',
    'email',
    'token_hash',
    'status',
    'expires_at',
    'accepted_at',
    'accepted_by_user_id',
    'revoked_at',
    'revoked_by_membership_id',
    'resent_at',
    'resent_count',
])]
#[Hidden(['token_hash'])]
class TenantInvitation extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => TenantInvitationStatus::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
            'resent_at' => 'datetime',
            'resent_count' => 'integer',
        ];
    }

    public function isExpired(): bool
    {
        return $this->status === TenantInvitationStatus::Pending && $this->expires_at->isPast();
    }

    public function isPendingAndValid(): bool
    {
        return $this->status === TenantInvitationStatus::Pending && ! $this->expires_at->isPast();
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<TenantMembership, $this> */
    public function invitedByMembership(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'invited_by_membership_id');
    }

    /** @return BelongsTo<TenantMembership, $this> */
    public function revokedByMembership(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'revoked_by_membership_id');
    }

    /** @return BelongsTo<User, $this> */
    public function acceptedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by_user_id');
    }

    /** @return BelongsTo<TenantRole, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(TenantRole::class, 'tenant_role_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
