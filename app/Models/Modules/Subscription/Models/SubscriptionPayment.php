<?php

namespace App\Models\Modules\Subscription\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $amount_idr
 * @property CarbonImmutable|null $paid_at
 * @property array<string, mixed>|null $safe_metadata
 */
#[Fillable([
    'tenant_id', 'subscription_invoice_id', 'provider_code', 'provider_payment_id', 'status', 'amount_idr',
    'currency', 'paid_at', 'safe_metadata',
])]
class SubscriptionPayment extends Model
{
    protected function casts(): array
    {
        return [
            'amount_idr' => 'integer',
            'paid_at' => 'immutable_datetime',
            'safe_metadata' => 'array',
        ];
    }

    /** @return BelongsTo<SubscriptionInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SubscriptionInvoice::class, 'subscription_invoice_id');
    }
}
