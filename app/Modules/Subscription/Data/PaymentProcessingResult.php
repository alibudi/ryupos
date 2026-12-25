<?php

namespace App\Modules\Subscription\Data;

final readonly class PaymentProcessingResult
{
    public function __construct(
        public string $status,
        public ?int $invoiceId = null,
        public ?string $reason = null,
    ) {}
}
