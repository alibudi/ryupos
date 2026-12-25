<?php

namespace App\Models\Modules\Subscription\Models;

use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\Platform\Models\PlanVersion;
use App\Models\User;
use App\Modules\Subscription\Enums\BillingInterval;
use App\Modules\Subscription\Enums\InvoiceStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property InvoiceStatus $status
 * @property BillingInterval $billing_interval
 * @property int $amount_idr
 * @property array<string, mixed> $plan_snapshot
 * @property CarbonImmutable|null $due_at
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $reminder_15_days_sent_at
 * @property CarbonImmutable|null $period_started_at
 * @property CarbonImmutable|null $period_ends_at
 * @property-read string $invoice_number
 * @property-read User|null $createdByUser
 */
#[Fillable([
    'tenant_id', 'subscription_id', 'plan_version_id', 'created_by_user_id', 'invoice_number', 'invoice_type',
    'status', 'billing_interval', 'amount_idr', 'currency', 'plan_snapshot', 'idempotency_key', 'due_at', 'paid_at',
    'period_started_at', 'period_ends_at', 'payment_provider_code', 'payment_provider_reference', 'checkout_url',
    'reminder_15_days_sent_at',
])]
class SubscriptionInvoice extends Model
{
    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'billing_interval' => BillingInterval::class,
            'amount_idr' => 'integer',
            'plan_snapshot' => 'array',
            'due_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'reminder_15_days_sent_at' => 'immutable_datetime',
            'period_started_at' => 'immutable_datetime',
            'period_ends_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /** @return BelongsTo<PlanVersion, $this> */
    public function planVersion(): BelongsTo
    {
        return $this->belongsTo(PlanVersion::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return HasMany<SubscriptionPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }
}
