<?php

use App\Models\Modules\Subscription\Models\Subscription;
use App\Modules\Subscription\Enums\BillingInterval;
use App\Modules\Subscription\Enums\SubscriptionStatus;
use App\Modules\Subscription\Services\EffectiveSubscriptionAccess;

test('subscription access expires based on server period time', function () {
    $this->freezeTime();
    $subscription = new Subscription([
        'status' => SubscriptionStatus::Active,
        'billing_interval' => BillingInterval::Monthly,
        'amount_idr' => 100000,
        'plan_snapshot' => [
            'module_codes' => ['inventory'],
            'entitlements' => ['inventory.basic' => true],
            'limits' => ['inventory.outlets_limit' => 1],
        ],
        'current_period_started_at' => now()->subMonth(),
        'current_period_ends_at' => now()->subSecond(),
    ]);
    $access = new EffectiveSubscriptionAccess;

    expect($access->effectiveStatus($subscription))->toBe(SubscriptionStatus::Expired)
        ->and($access->canOperate($subscription))->toBeFalse()
        ->and($access->hasFeature($subscription, 'inventory.basic'))->toBeFalse();
});

test('configured grace applies after a trial ends and access expires after grace', function () {
    $this->freezeTime();
    config(['subscription.grace_days' => 3]);
    $subscription = new Subscription([
        'status' => SubscriptionStatus::Trialing,
        'billing_interval' => BillingInterval::Monthly,
        'amount_idr' => 100000,
        'plan_snapshot' => [
            'module_codes' => ['inventory'],
            'entitlements' => ['inventory.basic' => true],
            'limits' => ['inventory.outlets_limit' => 1],
        ],
        'trial_ends_at' => now()->subHour(),
    ]);
    $access = new EffectiveSubscriptionAccess;

    expect($access->effectiveStatus($subscription))->toBe(SubscriptionStatus::PastDue)
        ->and($access->canOperate($subscription))->toBeTrue();

    $this->travel(4)->days();

    expect($access->effectiveStatus($subscription))->toBe(SubscriptionStatus::Expired)
        ->and($access->canOperate($subscription))->toBeFalse();
});

test('a paid future plan change becomes the effective snapshot at its period boundary', function () {
    $this->freezeTime();
    $subscription = new Subscription([
        'status' => SubscriptionStatus::Active,
        'billing_interval' => BillingInterval::Monthly,
        'amount_idr' => 100000,
        'plan_snapshot' => [
            'module_codes' => ['inventory'],
            'entitlements' => ['inventory.basic' => true],
            'limits' => ['inventory.outlets_limit' => 1],
        ],
        'current_period_started_at' => now()->subMonth(),
        'current_period_ends_at' => now()->addDay(),
        'pending_plan_snapshot' => [
            'module_codes' => ['inventory', 'point_of_sales'],
            'entitlements' => ['point_of_sales.checkout' => true],
            'limits' => ['inventory.outlets_limit' => 3],
        ],
        'pending_period_started_at' => now()->addDay(),
        'pending_period_ends_at' => now()->addYear(),
    ]);
    $access = new EffectiveSubscriptionAccess;

    expect($access->hasFeature($subscription, 'inventory.basic'))->toBeTrue()
        ->and($access->hasFeature($subscription, 'point_of_sales.checkout'))->toBeFalse();

    $this->travel(2)->days();

    expect($access->hasFeature($subscription, 'inventory.basic'))->toBeFalse()
        ->and($access->hasFeature($subscription, 'point_of_sales.checkout'))->toBeTrue()
        ->and($access->limit($subscription, 'inventory.outlets_limit'))->toBe(3);
});

test('limits preserve explicit unlimited values and deny undefined limits', function () {
    $subscription = new Subscription([
        'status' => SubscriptionStatus::Active,
        'billing_interval' => BillingInterval::Monthly,
        'amount_idr' => 100000,
        'plan_snapshot' => [
            'module_codes' => ['inventory'],
            'entitlements' => ['inventory.basic' => true],
            'limits' => ['inventory.outlets_limit' => null],
        ],
        'current_period_ends_at' => now()->addMonth(),
    ]);
    $access = new EffectiveSubscriptionAccess;

    expect($access->limit($subscription, 'inventory.outlets_limit'))->toBeNull()
        ->and($access->limit($subscription, 'inventory.warehouses_limit'))->toBe(0);
});
