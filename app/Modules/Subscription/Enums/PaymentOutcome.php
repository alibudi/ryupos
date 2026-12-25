<?php

namespace App\Modules\Subscription\Enums;

enum PaymentOutcome: string
{
    case Pending = 'pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
}
