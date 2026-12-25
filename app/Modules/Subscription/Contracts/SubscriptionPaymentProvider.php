<?php

namespace App\Modules\Subscription\Contracts;

use App\Models\Modules\Subscription\Models\SubscriptionInvoice;
use App\Modules\Subscription\Data\HostedCheckoutSession;
use App\Modules\Subscription\Data\VerifiedPaymentEvent;

interface SubscriptionPaymentProvider
{
    public function createCheckout(SubscriptionInvoice $invoice): HostedCheckoutSession;

    /** @param array<string, string> $headers */
    public function verifyWebhook(string $rawBody, array $headers): VerifiedPaymentEvent;

    public function reconcile(SubscriptionInvoice $invoice): ?VerifiedPaymentEvent;
}
