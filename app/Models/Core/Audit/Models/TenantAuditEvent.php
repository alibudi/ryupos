<?php

namespace App\Models\Core\Audit\Models;

use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Core\Tenancy\Models\TenantMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int|null $actor_user_id
 * @property int|null $actor_membership_id
 * @property string $event_name
 * @property string $subject_type
 * @property int $subject_id
 * @property string|null $description
 * @property array<string, mixed>|null $before_values
 * @property array<string, mixed>|null $after_values
 * @property array<string, mixed>|null $metadata
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon $occurred_at
 * @property Carbon $created_at
 */
#[Fillable([
    'tenant_id',
    'actor_user_id',
    'actor_membership_id',
    'event_name',
    'subject_type',
    'subject_id',
    'description',
    'before_values',
    'after_values',
    'metadata',
    'ip_address',
    'user_agent',
    'occurred_at',
    'created_at',
])]
class TenantAuditEvent extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'before_values' => 'array',
            'after_values' => 'array',
            'metadata' => 'array',
            'occurred_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /** @return BelongsTo<TenantMembership, $this> */
    public function actorMembership(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'actor_membership_id');
    }
}

