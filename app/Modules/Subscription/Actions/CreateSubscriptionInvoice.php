<?php

namespace App\Modules\Subscription\Actions;

use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\Platform\Models\Plan;
use App\Models\Modules\Platform\Models\PlanVersion;
use App\Models\Modules\Subscription\Models\Subscription;
use App\Models\Modules\Subscription\Models\SubscriptionInvoice;
use App\Models\User;
use App\Modules\Subscription\Enums\BillingInterval;
use App\Modules\Subscription\Enums\InvoiceStatus;
use App\Modules\Subscription\Enums\SubscriptionStatus;
use App\Modules\Subscription\Exceptions\PlanTermsChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateSubscriptionInvoice
{
    public function handle(
        Tenant $tenant,
        User $actor,
        PlanVersion $selectedPlanVersion,
        BillingInterval $billingInterval,
        string $idempotencyKey,
    ): SubscriptionInvoice {
        return DB::transaction(function () use ($tenant, $actor, $selectedPlanVersion, $billingInterval, $idempotencyKey): SubscriptionInvoice {
            Tenant::query()->lockForUpdate()->findOrFail($tenant->getKey());
            $existingInvoice = SubscriptionInvoice::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingInvoice !== null) {
                if ($existingInvoice->plan_version_id !== $selectedPlanVersion->getKey()
                    || $existingInvoice->billing_interval !== $billingInterval
                ) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This request key was already used with different plan terms.']);
                }

                return $existingInvoice;
            }

            $plan = Plan::query()->lockForUpdate()->findOrFail($selectedPlanVersion->plan_id);
            $currentVersion = $plan->versions()
                ->whereNotNull('sellable_at')
                ->first();

            if ($plan->status !== 'active' || $currentVersion === null) {
                throw ValidationException::withMessages(['plan' => 'Paket ini tidak tersedia untuk pembelian baru.']);
            }

            if ($currentVersion->isNot($selectedPlanVersion)) {
                throw new PlanTermsChanged($currentVersion);
            }

            $amount = match ($billingInterval) {
                BillingInterval::Monthly => $selectedPlanVersion->monthly_price_idr,
                BillingInterval::Yearly => $selectedPlanVersion->yearly_price_idr,
            };

            if ($amount === null || $amount < 1) {
                throw ValidationException::withMessages(['billing_interval' => 'Paket ini tidak tersedia pada periode yang dipilih.']);
            }

            $subscription = Subscription::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereIn('status', [SubscriptionStatus::Pending, SubscriptionStatus::Trialing, SubscriptionStatus::Active, SubscriptionStatus::PastDue])
                ->lockForUpdate()
                ->first();

            if ($subscription?->pending_plan_snapshot !== null) {
                if ($subscription->pending_period_started_at?->greaterThan(now())) {
                    throw ValidationException::withMessages(['subscription' => 'Selesaikan periode perubahan paket yang sudah dibayar sebelum membuat invoice berikutnya.']);
                }

                $subscription->forceFill([
                    'plan_version_id' => $subscription->pending_plan_version_id,
                    'billing_interval' => $subscription->pending_billing_interval,
                    'amount_idr' => $subscription->pending_amount_idr,
                    'plan_snapshot' => $subscription->pending_plan_snapshot,
                    'current_period_started_at' => $subscription->pending_period_started_at,
                    'current_period_ends_at' => $subscription->pending_period_ends_at,
                    'pending_plan_version_id' => null,
                    'pending_billing_interval' => null,
                    'pending_amount_idr' => null,
                    'pending_plan_snapshot' => null,
                    'pending_period_started_at' => null,
                    'pending_period_ends_at' => null,
                ])->save();
            }

            $planSnapshot = [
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
            if ($subscription?->status === SubscriptionStatus::Pending) {
                throw ValidationException::withMessages(['subscription' => 'Selesaikan atau tunggu invoice yang sedang menunggu pembayaran.']);
            }

            if ($subscription?->invoices()->where('status', InvoiceStatus::Pending)->exists()) {
                throw ValidationException::withMessages(['subscription' => 'Selesaikan invoice yang sedang menunggu pembayaran terlebih dahulu.']);
            }

            $invoiceType = $subscription === null ? 'initial' : 'renewal';

            if ($subscription === null) {
                $subscription = Subscription::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'plan_version_id' => $selectedPlanVersion->getKey(),
                    'created_by_user_id' => $actor->getKey(),
                    'status' => SubscriptionStatus::Pending,
                    'billing_interval' => $billingInterval,
                    'amount_idr' => $amount,
                    'currency' => 'IDR',
                    'plan_snapshot' => $planSnapshot,
                ]);
            }

            $periodStartsAt = $invoiceType === 'initial'
                || $subscription->status === SubscriptionStatus::Trialing
                ? now()
                : ($subscription->pending_period_ends_at ?? $subscription->current_period_ends_at ?? now());

            if ($periodStartsAt->lessThan(now())) {
                $periodStartsAt = now();
            }
            $periodEndsAt = match ($billingInterval) {
                BillingInterval::Monthly => $periodStartsAt->addMonthNoOverflow(),
                BillingInterval::Yearly => $periodStartsAt->addYearNoOverflow(),
            };

            return $subscription->invoices()->create([
                'tenant_id' => $tenant->getKey(),
                'plan_version_id' => $selectedPlanVersion->getKey(),
                'created_by_user_id' => $actor->getKey(),
                'invoice_number' => 'RYU-'.now()->format('Ymd').'-'.Str::upper(Str::random(12)),
                'invoice_type' => $invoiceType,
                'status' => InvoiceStatus::Pending,
                'billing_interval' => $billingInterval,
                'amount_idr' => $amount,
                'currency' => 'IDR',
                'plan_snapshot' => $planSnapshot,
                'idempotency_key' => $idempotencyKey,
                'due_at' => $invoiceType === 'renewal' ? $periodStartsAt : now()->addDay(),
                'period_started_at' => $periodStartsAt,
                'period_ends_at' => $periodEndsAt,
            ]);
        }, 3);
    }
}
