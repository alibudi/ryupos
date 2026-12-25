<?php

namespace App\Modules\Subscription\Exceptions;

use App\Models\Modules\Platform\Models\PlanVersion;
use RuntimeException;

class PlanTermsChanged extends RuntimeException
{
    public function __construct(public PlanVersion $currentPlanVersion)
    {
        parent::__construct('The published plan terms changed. The tenant must review and reconfirm the current price.');
    }
}
