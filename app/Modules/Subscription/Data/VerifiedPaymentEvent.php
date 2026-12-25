<?php

namespace App\Modules\Subscription\Data;

use App\Modules\Subscription\Enums\PaymentOutcome;

final readonly class VerifiedPaymentEvent
{
    /** @param array<string, scalar|null> $safeMetadata */
    public function __construct(
        public string $providerCode,
        public string $eventId,
        public string $eventType,
        public string $invoiceNumber,
        public PaymentOutcome $outcome,
        public int $amountIdr,
        public string $currency,
        public ?string $providerPaymentId,
        public array $safeMetadata = [],
    ) {}
}
