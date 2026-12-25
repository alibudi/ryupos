<?php

namespace App\Modules\Subscription\Actions;

use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\Subscription\Models\Subscription;
use App\Modules\Subscription\Exceptions\SubscriptionLimitExceeded;
use App\Modules\Subscription\Services\EffectiveSubscriptionAccess;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RunWithinSubscriptionLimit
{
    /**
     * @template TResult
     *
     * @param  Closure(Subscription): int  $currentUsage  Must count tenant-scoped active resources.
     * @param  Closure(): TResult  $create  Must persist the resource in this transaction.
     * @return TResult
     */
    public function handle(
        Tenant $tenant,
        string $featureCode,
        Closure $currentUsage,
        Closure $create,
        int $requested = 1,
    ): mixed {
        if ($requested < 1) {
            throw ValidationException::withMessages(['quantity' => 'Requested resource count must be positive.']);
        }

        return DB::transaction(function () use ($tenant, $featureCode, $currentUsage, $create, $requested): mixed {
            Tenant::query()->lockForUpdate()->findOrFail($tenant->getKey());
            $subscription = Subscription::query()
                ->where('tenant_id', $tenant->getKey())
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($subscription === null) {
                throw ValidationException::withMessages(['subscription' => 'An active subscription is required.']);
            }

            $limit = app(EffectiveSubscriptionAccess::class)->limit($subscription, $featureCode);
            $usage = $currentUsage($subscription);

            if ($limit !== null && $usage + $requested > $limit) {
                throw new SubscriptionLimitExceeded($featureCode, $limit, $usage);
            }

            return $create();
        }, 3);
    }
}
