<?php

namespace App\Models\Modules\Subscription\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<string, mixed>|null $safe_metadata
 * @property CarbonImmutable|null $received_at
 * @property CarbonImmutable|null $processed_at
 */
#[Fillable([
    'provider_code', 'provider_event_id', 'event_type', 'subscription_invoice_id', 'status', 'safe_metadata',
    'rejection_reason', 'received_at', 'processed_at',
])]
class SubscriptionWebhookEvent extends Model
{
    protected function casts(): array
    {
        return [
            'safe_metadata' => 'array',
            'received_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<SubscriptionInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SubscriptionInvoice::class, 'subscription_invoice_id');
    }
}
