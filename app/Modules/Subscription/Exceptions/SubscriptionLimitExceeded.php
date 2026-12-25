<?php

namespace App\Modules\Subscription\Exceptions;

use RuntimeException;

class SubscriptionLimitExceeded extends RuntimeException
{
    public function __construct(
        public readonly string $featureCode,
        public readonly int $limit,
        public readonly int $currentUsage,
    ) {
        parent::__construct("The subscription limit [{$featureCode}] of {$limit} has been reached.");
    }
}
