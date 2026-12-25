<?php

namespace App\Modules\Subscription\Services;

use App\Models\Modules\Subscription\Models\Subscription;
use App\Modules\Subscription\Enums\SubscriptionStatus;
use Carbon\CarbonImmutable;

class EffectiveSubscriptionAccess
{
    public function effectiveStatus(Subscription $subscription): SubscriptionStatus
    {
        $now = now();

        if ($subscription->status === SubscriptionStatus::Cancelled || $subscription->status === SubscriptionStatus::Expired) {
            return $subscription->status;
        }

        $periodEndsAt = $this->effectivePeriodEndsAt($subscription);

        if (in_array($subscription->status, [SubscriptionStatus::Active, SubscriptionStatus::Trialing], true)
            && $periodEndsAt?->lessThanOrEqualTo($now)
        ) {
            if ($subscription->cancel_at_period_end) {
                return SubscriptionStatus::Cancelled;
            }

            $graceDays = (int) config('subscription.grace_days', 0);

            if ($graceDays > 0) {
                $graceEndsAt = $periodEndsAt->addDays($graceDays);

                return $graceEndsAt->greaterThan($now)
                    ? SubscriptionStatus::PastDue
                    : SubscriptionStatus::Expired;
            }

            return SubscriptionStatus::Expired;
        }

        if ($subscription->status === SubscriptionStatus::PastDue
            && ($subscription->grace_ends_at === null || $subscription->grace_ends_at->lessThanOrEqualTo($now))
        ) {
            return SubscriptionStatus::Expired;
        }

        return $subscription->status;
    }

    public function canOperate(Subscription $subscription): bool
    {
        return in_array($this->effectiveStatus($subscription), [
            SubscriptionStatus::Trialing,
            SubscriptionStatus::Active,
            SubscriptionStatus::PastDue,
        ], true);
    }

    public function hasFeature(Subscription $subscription, string $featureCode): bool
    {
        $snapshot = $this->effectiveSnapshot($subscription);

        return $this->canOperate($subscription)
            && ($snapshot['entitlements'][$featureCode] ?? false) === true;
    }

    public function hasModule(Subscription $subscription, string $moduleCode): bool
    {
        return $this->canOperate($subscription)
            && in_array($moduleCode, $this->effectiveSnapshot($subscription)['module_codes'] ?? [], true);
    }

    public function limit(Subscription $subscription, string $featureCode): ?int
    {
        if (! $this->canOperate($subscription)) {
            return 0;
        }

        $limits = $this->effectiveSnapshot($subscription)['limits'] ?? [];

        if (! is_array($limits) || ! array_key_exists($featureCode, $limits)) {
            return 0;
        }

        $limit = $limits[$featureCode];

        if ($limit === null) {
            return null;
        }

        return is_int($limit) ? $limit : 0;
    }

    /** @return array<string, mixed> */
    public function effectiveSnapshot(Subscription $subscription): array
    {
        if ($subscription->pending_plan_snapshot !== null
            && $subscription->pending_period_started_at?->lessThanOrEqualTo(now())
        ) {
            return $subscription->pending_plan_snapshot;
        }

        return $subscription->plan_snapshot;
    }

    public function effectivePeriodEndsAt(Subscription $subscription): ?CarbonImmutable
    {
        if ($subscription->pending_period_ends_at !== null
            && $subscription->pending_period_started_at?->lessThanOrEqualTo(now())
        ) {
            return $subscription->pending_period_ends_at;
        }

        return $subscription->current_period_ends_at
            ?? ($subscription->status === SubscriptionStatus::Trialing ? $subscription->trial_ends_at : null);
    }
}
