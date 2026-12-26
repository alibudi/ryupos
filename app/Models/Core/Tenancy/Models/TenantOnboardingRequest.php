<?php

namespace App\Models\Core\Tenancy\Models;

use App\Models\Core\Organization\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string $idempotency_key
 * @property string $request_hash
 * @property string $status
 * @property int|null $tenant_id
 * @property int|null $branch_id
 */
#[Fillable(['user_id', 'idempotency_key', 'request_hash', 'status', 'tenant_id', 'branch_id'])]
class TenantOnboardingRequest extends Model
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
