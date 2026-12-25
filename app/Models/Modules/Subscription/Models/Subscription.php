<?php

namespace App\Models\Modules\Subscription\Models;

use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\Platform\Models\PlanVersion;
use App\Modules\Subscription\Enums\BillingInterval;
use App\Modules\Subscription\Enums\SubscriptionStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property SubscriptionStatus $status
 * @property BillingInterval $billing_interval
 * @property int $amount_idr
 * @property array<string, mixed> $plan_snapshot
 * @property CarbonImmutable|null $trial_started_at
 * @property CarbonImmutable|null $trial_ends_at
 * @property CarbonImmutable|null $current_period_started_at
 * @property CarbonImmutable|null $current_period_ends_at
 * @property CarbonImmutable|null $grace_ends_at
 * @property bool $cancel_at_period_end
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable|null $expired_at
 * @property BillingInterval|null $pending_billing_interval
 * @property int|null $pending_amount_idr
 * @property array<string, mixed>|null $pending_plan_snapshot
 * @property CarbonImmutable|null $pending_period_started_at
 * @property CarbonImmutable|null $pending_period_ends_at
 * @property-read Collection<int, SubscriptionInvoice> $invoices
 */
#[Fillable([
    'tenant_id', 'plan_version_id', 'created_by_user_id', 'status', 'billing_interval', 'amount_idr', 'currency',
    'plan_snapshot', 'trial_started_at', 'trial_ends_at', 'current_period_started_at', 'current_period_ends_at',
    'grace_ends_at', 'cancel_at_period_end', 'cancelled_at', 'expired_at',
    'pending_plan_version_id', 'pending_billing_interval', 'pending_amount_idr', 'pending_plan_snapshot',
    'pending_period_started_at', 'pending_period_ends_at',
])]
class Subscription extends Model
{
    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'billing_interval' => BillingInterval::class,
            'amount_idr' => 'integer',
            'plan_snapshot' => 'array',
            'trial_started_at' => 'immutable_datetime',
            'trial_ends_at' => 'immutable_datetime',
            'current_period_started_at' => 'immutable_datetime',
            'current_period_ends_at' => 'immutable_datetime',
            'grace_ends_at' => 'immutable_datetime',
            'cancel_at_period_end' => 'boolean',
            'cancelled_at' => 'immutable_datetime',
            'expired_at' => 'immutable_datetime',
            'pending_amount_idr' => 'integer',
            'pending_plan_snapshot' => 'array',
            'pending_period_started_at' => 'immutable_datetime',
            'pending_period_ends_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<PlanVersion, $this> */
    public function planVersion(): BelongsTo
    {
        return $this->belongsTo(PlanVersion::class);
    }

    /** @return HasMany<SubscriptionInvoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(SubscriptionInvoice::class);
    }
}
