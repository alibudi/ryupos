<?php

namespace App\Modules\Subscription\Actions;

use App\Core\Audit\Enums\TenantAuditEventName;
use App\Core\Audit\TenantAuditLogger;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\Platform\Models\Plan;
use App\Models\Modules\Platform\Models\PlanVersion;
use App\Models\Modules\Subscription\Models\Subscription;
use App\Models\User;
use App\Modules\Subscription\Enums\BillingInterval;
use App\Modules\Subscription\Enums\SubscriptionStatus;
use App\Modules\Subscription\Exceptions\PlanTermsChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StartSubscriptionTrial
{
    public function handle(Tenant $tenant, User $actor, PlanVersion $selectedPlanVersion, BillingInterval $billingInterval): Subscription
    {
        $currentVersion = PlanVersion::query()
            ->where('plan_id', $selectedPlanVersion->plan_id)
            ->whereNotNull('sellable_at')
            ->whereHas('plan', fn ($query) => $query->where('status', 'active'))
            ->first();

        if ($currentVersion === null) {
            throw ValidationException::withMessages(['plan' => 'Paket ini tidak tersedia untuk pembelian baru.']);
        }

        if ($currentVersion->isNot($selectedPlanVersion)) {
            throw new PlanTermsChanged($currentVersion);
        }

        if ($selectedPlanVersion->trial_days < 1) {
            throw ValidationException::withMessages(['plan' => 'Trial tidak tersedia untuk paket ini.']);
        }

        $amount = match ($billingInterval) {
            BillingInterval::Monthly => $selectedPlanVersion->monthly_price_idr,
            BillingInterval::Yearly => $selectedPlanVersion->yearly_price_idr,
        };

        if ($amount === null) {
            throw ValidationException::withMessages(['billing_interval' => 'Paket ini tidak tersedia pada periode yang dipilih.']);
        }

        return DB::transaction(function () use ($tenant, $actor, $selectedPlanVersion, $billingInterval, $amount): Subscription {
            $lockedTenant = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($lockedTenant->status, ['pending', 'active'], true)) {
                throw ValidationException::withMessages(['tenant' => 'Tenant tidak dapat memulai trial pada status saat ini.']);
            }

            $plan = Plan::query()->lockForUpdate()->findOrFail($selectedPlanVersion->plan_id);
            $currentVersion = $plan->versions()->whereNotNull('sellable_at')->first();

            if ($plan->status !== 'active' || $currentVersion === null) {
                throw ValidationException::withMessages(['plan' => 'Paket ini tidak tersedia untuk trial.']);
            }

            if ($currentVersion->isNot($selectedPlanVersion)) {
                throw new PlanTermsChanged($currentVersion);
            }

            if (Subscription::query()->where('tenant_id', $lockedTenant->getKey())->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['subscription' => 'Tenant ini pernah memulai trial atau subscription. Trial hanya dapat digunakan sekali.']);
            }

            $startedAt = now();
            $trialEndsAt = $startedAt->addDays($selectedPlanVersion->trial_days);
            $snapshot = [
                'plan_id' => $selectedPlanVersion->plan_id,
                'plan_slug' => $selectedPlanVersion->plan->slug,
                'plan_name' => $selectedPlanVersion->display_name,
                'plan_version_id' => $selectedPlanVersion->getKey(),
                'version' => $selectedPlanVersion->version,
                'interval' => $billingInterval->value,
                'amount_idr' => $amount,
                'module_codes' => $selectedPlanVersion->module_codes,
                'entitlements' => $selectedPlanVersion->entitlements,
                'limits' => $selectedPlanVersion->limits,
                'trial_days' => $selectedPlanVersion->trial_days,
            ];

            $subscription = Subscription::query()->create([
                'tenant_id' => $lockedTenant->getKey(),
                'plan_version_id' => $selectedPlanVersion->getKey(),
                'created_by_user_id' => $actor->getKey(),
                'status' => SubscriptionStatus::Trialing,
                'billing_interval' => $billingInterval,
                'amount_idr' => $amount,
                'currency' => 'IDR',
                'plan_snapshot' => $snapshot,
                'trial_started_at' => $startedAt,
                'trial_ends_at' => $trialEndsAt,
                'current_period_started_at' => $startedAt,
                'current_period_ends_at' => $trialEndsAt,
            ]);

            $previousTenantStatus = $lockedTenant->status;
            if ($lockedTenant->status === 'pending') {
                $lockedTenant->forceFill(['status' => 'active'])->save();
            }

            $audit = app(TenantAuditLogger::class);
            $audit->record(
                tenantId: (int) $lockedTenant->getKey(),
                event: TenantAuditEventName::SubscriptionTrialStarted,
                subjectType: Subscription::class,
                subjectId: (int) $subscription->getKey(),
                actorUserId: (int) $actor->getKey(),
                description: 'Trial subscription dimulai.',
                afterValues: [
                    'status' => SubscriptionStatus::Trialing->value,
                    'plan_version_id' => $selectedPlanVersion->getKey(),
                    'billing_interval' => $billingInterval->value,
                ],
            );

            if ($previousTenantStatus === 'pending') {
                $audit->record(
                    tenantId: (int) $lockedTenant->getKey(),
                    event: TenantAuditEventName::ActivationApproved,
                    subjectType: Tenant::class,
                    subjectId: (int) $lockedTenant->getKey(),
                    actorUserId: (int) $actor->getKey(),
                    description: 'Tenant diaktifkan melalui trial subscription yang valid.',
                    beforeValues: ['status' => 'pending'],
                    afterValues: ['status' => 'active'],
                    metadata: ['source' => 'trial'],
                );
            }

            return $subscription;
        }, 3);
    }
}
