<?php

namespace App\Modules\Subscription\Services;

use App\Modules\Subscription\Contracts\SubscriptionPaymentProvider;
use LogicException;

class PaymentProviderRegistry
{
    public function configuredProvider(): ?SubscriptionPaymentProvider
    {
        $providerCode = config('subscription.provider');

        if (! is_string($providerCode) || $providerCode === '') {
            return null;
        }

        $providerClass = config("subscription.providers.{$providerCode}");

        if (! is_string($providerClass) || $providerClass === '') {
            return null;
        }

        $provider = app($providerClass);

        if (! $provider instanceof SubscriptionPaymentProvider) {
            throw new LogicException('Configured subscription payment provider must implement the provider contract.');
        }

        return $provider;
    }
}
