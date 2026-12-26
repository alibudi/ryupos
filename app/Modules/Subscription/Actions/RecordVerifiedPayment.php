<?php

namespace App\Modules\Subscription\Actions;

use App\Core\Audit\Enums\TenantAuditEventName;
use App\Core\Audit\TenantAuditLogger;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\Platform\Models\PlatformAuditEvent;
use App\Models\Modules\Subscription\Models\SubscriptionInvoice;
use App\Models\Modules\Subscription\Models\SubscriptionPayment;
use App\Models\Modules\Subscription\Models\SubscriptionWebhookEvent;
use App\Modules\Subscription\Data\PaymentProcessingResult;
use App\Modules\Subscription\Data\VerifiedPaymentEvent;
use App\Modules\Subscription\Enums\BillingInterval;
use App\Modules\Subscription\Enums\InvoiceStatus;
use App\Modules\Subscription\Enums\PaymentOutcome;
use App\Modules\Subscription\Enums\SubscriptionStatus;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RecordVerifiedPayment
{
    public function handle(VerifiedPaymentEvent $event): PaymentProcessingResult
    {
        try {
            return DB::transaction(function () use ($event): PaymentProcessingResult {
                $webhookEvent = SubscriptionWebhookEvent::query()->firstOrCreate(
                    ['provider_code' => $event->providerCode, 'provider_event_id' => $event->eventId],
                    [
                        'event_type' => $event->eventType,
                        'status' => 'received',
                        'safe_metadata' => $this->safeMetadata($event->safeMetadata),
                        'received_at' => now(),
                    ],
                );

                if (! $webhookEvent->wasRecentlyCreated) {
                    return new PaymentProcessingResult('duplicate', $webhookEvent->subscription_invoice_id);
                }

                $invoice = SubscriptionInvoice::query()
                    ->where('invoice_number', $event->invoiceNumber)
                    ->lockForUpdate()
                    ->first();

                if ($invoice === null) {
                    return $this->reject($webhookEvent, 'unknown_invoice', 'Invoice reference was not found.');
                }

                $webhookEvent->subscription_invoice_id = $invoice->getKey();

                if ($event->currency !== 'IDR' || $event->currency !== $invoice->currency || $event->amountIdr !== $invoice->amount_idr) {
                    return $this->reject($webhookEvent, 'amount_or_currency_mismatch', 'Verified payment amount or currency did not match the invoice.');
                }

                if ($event->outcome === PaymentOutcome::Failed) {
                    $webhookEvent->forceFill(['status' => 'verified_failed', 'processed_at' => now()])->save();

                    return new PaymentProcessingResult('failed', (int) $invoice->getKey());
                }

                if ($event->outcome !== PaymentOutcome::Succeeded) {
                    $webhookEvent->forceFill(['status' => 'verified_pending', 'processed_at' => now()])->save();

                    return new PaymentProcessingResult('pending', (int) $invoice->getKey());
                }

                if ($event->providerPaymentId === null || $event->providerPaymentId === '') {
                    return $this->reject($webhookEvent, 'missing_provider_payment_id', 'Successful payment event has no provider payment identifier.');
                }

                if (SubscriptionPayment::query()
                    ->where('provider_code', $event->providerCode)
                    ->where('provider_payment_id', $event->providerPaymentId)
                    ->exists()
                ) {
                    return $this->reject($webhookEvent, 'duplicate_provider_payment', 'Provider payment identifier was already recorded.');
                }

                if ($invoice->status !== InvoiceStatus::Pending) {
                    $webhookEvent->forceFill(['status' => 'ignored_final_invoice', 'processed_at' => now()])->save();

                    return new PaymentProcessingResult('ignored_final_invoice', (int) $invoice->getKey());
                }

                $tenant = Tenant::query()->lockForUpdate()->findOrFail($invoice->tenant_id);
                $subscription = $invoice->subscription()->lockForUpdate()->firstOrFail();

                if ($subscription->tenant_id !== $tenant->getKey()) {
                    return $this->reject($webhookEvent, 'tenant_mismatch', 'Invoice subscription does not belong to the same tenant.');
                }

                $paidAt = now();
                SubscriptionPayment::query()->create([
                    'tenant_id' => $invoice->tenant_id,
                    'subscription_invoice_id' => $invoice->getKey(),
                    'provider_code' => $event->providerCode,
                    'provider_payment_id' => $event->providerPaymentId,
                    'status' => 'succeeded',
                    'amount_idr' => $invoice->amount_idr,
                    'currency' => $invoice->currency,
                    'paid_at' => $paidAt,
                    'safe_metadata' => $this->safeMetadata($event->safeMetadata),
                ]);

                $periodStart = $invoice->period_started_at?->greaterThan($paidAt) === true
                    ? $invoice->period_started_at
                    : $paidAt;
                $periodEnd = $invoice->period_ends_at?->greaterThan($periodStart) === true
                    ? $invoice->period_ends_at
                    : match ($invoice->billing_interval) {
                        BillingInterval::Monthly => $periodStart->addMonthNoOverflow(),
                        BillingInterval::Yearly => $periodStart->addYearNoOverflow(),
                    };
                $invoice->forceFill(['status' => InvoiceStatus::Paid, 'paid_at' => $paidAt])->save();
                if ($invoice->invoice_type === 'renewal'
                    && $subscription->status === SubscriptionStatus::Active
                    && $periodStart->greaterThan($paidAt)
                ) {
                    $subscription->forceFill([
                        'cancel_at_period_end' => false,
                        'pending_plan_version_id' => $invoice->plan_version_id,
                        'pending_billing_interval' => $invoice->billing_interval->value,
                        'pending_amount_idr' => $invoice->amount_idr,
                        'pending_plan_snapshot' => $invoice->plan_snapshot,
                        'pending_period_started_at' => $periodStart,
                        'pending_period_ends_at' => $periodEnd,
                    ])->save();
                } else {
                    $subscription->forceFill([
                        'status' => SubscriptionStatus::Active,
                        'cancel_at_period_end' => false,
                        'plan_version_id' => $invoice->plan_version_id,
                        'billing_interval' => $invoice->billing_interval,
                        'amount_idr' => $invoice->amount_idr,
                        'currency' => $invoice->currency,
                        'plan_snapshot' => $invoice->plan_snapshot,
                        'current_period_started_at' => $paidAt,
                        'current_period_ends_at' => $periodEnd,
                        'grace_ends_at' => null,
                        'expired_at' => null,
                        'pending_plan_version_id' => null,
                        'pending_billing_interval' => null,
                        'pending_amount_idr' => null,
                        'pending_plan_snapshot' => null,
                        'pending_period_started_at' => null,
                        'pending_period_ends_at' => null,
                    ])->save();
                }
                $tenantActivated = false;
                if ($tenant->status === 'pending') {
                    $tenant->forceFill(['status' => 'active'])->save();
                    $tenantActivated = true;
                }

                $webhookEvent->forceFill(['status' => 'processed', 'processed_at' => $paidAt])->save();
                PlatformAuditEvent::query()->create([
                    'event_type' => 'subscription.payment_verified',
                    'subject_type' => SubscriptionInvoice::class,
                    'subject_id' => $invoice->getKey(),
                    'after_values' => [
                        'invoice_number' => $invoice->invoice_number,
                        'status' => InvoiceStatus::Paid->value,
                        'subscription_status' => SubscriptionStatus::Active->value,
                        'tenant_status' => $tenant->status,
                        'tenant_activated' => $tenantActivated,
                        'amount_idr' => $invoice->amount_idr,
                        'currency' => $invoice->currency,
                    ],
                ]);

                $tenantAudit = app(TenantAuditLogger::class);
                $tenantAudit->record(
                    tenantId: (int) $tenant->getKey(),
                    event: TenantAuditEventName::SubscriptionPaymentVerified,
                    subjectType: SubscriptionInvoice::class,
                    subjectId: (int) $invoice->getKey(),
                    actorUserId: null,
                    actorMembershipId: null,
                    description: 'Pembayaran subscription terverifikasi.',
                    afterValues: [
                        'invoice_number' => $invoice->invoice_number,
                        'status' => InvoiceStatus::Paid->value,
                        'amount_idr' => $invoice->amount_idr,
                        'currency' => $invoice->currency,
                    ],
                    metadata: ['provider_code' => $event->providerCode, 'actor_type' => 'system'],
                );

                if ($tenantActivated) {
                    $tenantAudit->record(
                        tenantId: (int) $tenant->getKey(),
                        event: TenantAuditEventName::ActivationApproved,
                        subjectType: Tenant::class,
                        subjectId: (int) $tenant->getKey(),
                        actorUserId: null,
                        actorMembershipId: null,
                        description: 'Tenant diaktifkan melalui pembayaran terverifikasi.',
                        beforeValues: ['status' => 'pending'],
                        afterValues: ['status' => 'active'],
                        metadata: ['source' => 'verified_payment', 'provider_code' => $event->providerCode],
                    );
                }

                $tenantAudit = app(TenantAuditLogger::class);
            $tenantAudit->record(
                tenantId: (int) $tenant->getKey(),
                event: TenantAuditEventName::SubscriptionPaymentVerified,
                subjectType: SubscriptionInvoice::class,
                subjectId: (int) $invoice->getKey(),
                actorUserId: null,
                actorMembershipId: null,
                description: 'Pembayaran subscription terverifikasi.',
                afterValues: [
                    'invoice_number' => $invoice->invoice_number,
                    'status' => InvoiceStatus::Paid->value,
                    'amount_idr' => $invoice->amount_idr,
                    'currency' => $invoice->currency,
                ],
                metadata: ['provider_code' => $event->providerCode, 'actor_type' => 'system'],
            );

            if ($tenantActivated) {
                $tenantAudit->record(
                    tenantId: (int) $tenant->getKey(),
                    event: TenantAuditEventName::ActivationApproved,
                    subjectType: Tenant::class,
                    subjectId: (int) $tenant->getKey(),
                    actorUserId: null,
                    actorMembershipId: null,
                    description: 'Tenant diaktifkan melalui pembayaran terverifikasi.',
                    beforeValues: ['status' => 'pending'],
                    afterValues: ['status' => 'active'],
                    metadata: ['source' => 'verified_payment', 'provider_code' => $event->providerCode],
                );
            }

            return new PaymentProcessingResult('processed', (int) $invoice->getKey());
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = SubscriptionWebhookEvent::query()
                ->where('provider_code', $event->providerCode)
                ->where('provider_event_id', $event->eventId)
                ->first();

            if ($existing !== null) {
                return new PaymentProcessingResult('duplicate', $existing->subscription_invoice_id);
            }

            throw $exception;
        }
    }

    private function reject(SubscriptionWebhookEvent $webhookEvent, string $status, string $reason): PaymentProcessingResult
    {
        $webhookEvent->forceFill([
            'status' => 'rejected',
            'rejection_reason' => $reason,
            'processed_at' => now(),
        ])->save();

        return new PaymentProcessingResult($status, $webhookEvent->subscription_invoice_id, $reason);
    }

    /** @param array<string, scalar|null> $metadata
     * @return array<string, scalar|null>
     */
    private function safeMetadata(array $metadata): array
    {
        $safe = [];

        foreach ($metadata as $key => $value) {
            if (preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,49}$/', (string) $key) === 1
                && ! Str::contains(Str::lower((string) $key), ['token', 'secret', 'card', 'password', 'authorization'])
            ) {
                $safe[$key] = $value;
            }
        }

        return $safe;
    }
}
