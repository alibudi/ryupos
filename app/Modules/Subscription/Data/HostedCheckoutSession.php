<?php

namespace App\Modules\Subscription\Data;

final readonly class HostedCheckoutSession
{
    public function __construct(
        public string $providerCode,
        public string $providerReference,
        public string $checkoutUrl,
        public ?\DateTimeImmutable $expiresAt,
    ) {}
}
