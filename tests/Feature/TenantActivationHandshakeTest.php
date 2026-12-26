<?php

use App\Core\Tenancy\Actions\OnboardTenantWorkspace;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\Platform\Models\Plan;
use App\Models\Modules\Platform\Models\PlanVersion;
use App\Models\Modules\Platform\Models\PlatformAuditEvent;
use App\Models\Modules\Subscription\Models\Subscription;
use App\Models\Modules\Subscription\Models\SubscriptionPayment;
use App\Models\User;
use App\Modules\Subscription\Actions\CreateSubscriptionInvoice;
use App\Modules\Subscription\Actions\RecordVerifiedPayment;
use App\Modules\Subscription\Actions\StartSubscriptionTrial;
use App\Modules\Subscription\Data\VerifiedPaymentEvent;
use App\Modules\Subscription\Enums\BillingInterval;
use App\Modules\Subscription\Enums\PaymentOutcome;
use App\Modules\Subscription\Enums\SubscriptionStatus;
use Illuminate\Validation\ValidationException;

function activationPlanVersion(array $overrides = []): PlanVersion
{
    $plan = Plan::query()->create([
        'name' => 'Activation Plan',
        'slug' => 'activation-plan-'.uniqid(),
        'status' => 'active',
    ]);

    return $plan->versions()->create(array_merge([
        'version' => 1,
        'status' => 'published',
        'display_name' => 'Activation Plan',
        'description' => 'Activation handshake test fixture',
        'monthly_price_idr' => 150000,
        'yearly_price_idr' => 1500000,
        'module_codes' => ['inventory', 'point_of_sales'],
        'entitlements' => ['inventory.basic' => true, 'point_of_sales.checkout' => true],
        'limits' => ['inventory.outlets_limit' => 2],
        'trial_days' => 14,
        'sort_order' => 0,
        'is_featured' => false,
        'cta_label' => 'Pilih',
        'published_at' => now(),
        'sellable_at' => now(),
    ], $overrides));
}

function createPendingOnboardedWorkspace(string $slug = 'pending-activation'): array
{
    $owner = User::factory()->create(['email_verified_at' => now()]);
    $result = app(OnboardTenantWorkspace::class)->handle(
        actor: $owner,
        name: 'Pending Activation Cafe',
        slug: $slug,
        branchName: 'Cabang Utama',
        branchCode: 'ACT-01',
        idempotencyKey: 'activate-'.$slug.'-'.uniqid(),
    );

    return ['owner' => $owner, ...$result];
}

test('starting a valid trial atomically activates a pending tenant and rejects duplicate trials', function () {
    $workspace = createPendingOnboardedWorkspace('trial-activate');
    $planVersion = activationPlanVersion();

    expect($workspace['tenant']->status)->toBe('pending');

    $this->actingAs($workspace['owner'])
        ->post(route('tenant.billing.trial', ['tenant' => $workspace['tenant']->slug]), [
            'plan_version_id' => $planVersion->getKey(),
            'billing_interval' => 'monthly',
        ])
        ->assertRedirect(route('tenant.billing.show', ['tenant' => $workspace['tenant']->slug]));

    expect($workspace['tenant']->fresh()->status)->toBe('active')
        ->and(Subscription::query()->where('tenant_id', $workspace['tenant']->getKey())->value('status'))
        ->toBe(SubscriptionStatus::Trialing);

    // Operational route now unlocks after activation
    $this->actingAs($workspace['owner'])
        ->get(route('tenant.branches.dashboard', [
            'tenant' => $workspace['tenant']->slug,
            'branch' => $workspace['branch']->slug,
        ]))
        ->assertOk();

    // Retry trial is rejected and leaves single subscription
    expect(fn () => app(StartSubscriptionTrial::class)->handle(
        $workspace['tenant']->fresh(),
        $workspace['owner'],
        $planVersion,
        BillingInterval::Monthly,
    ))->toThrow(ValidationException::class);

    expect(Subscription::query()->where('tenant_id', $workspace['tenant']->getKey())->count())->toBe(1);
});

test('verified initial payment atomically activates a pending tenant and duplicate webhook is idempotent', function () {
    $workspace = createPendingOnboardedWorkspace('payment-activate');
    $planVersion = activationPlanVersion(['trial_days' => 0]);

    $invoice = app(CreateSubscriptionInvoice::class)->handle(
        $workspace['tenant'],
        $workspace['owner'],
        $planVersion,
        BillingInterval::Monthly,
        'inv-activate-1',
    );

    $event = new VerifiedPaymentEvent(
        providerCode: 'midtrans',
        eventId: 'evt-activate-001',
        eventType: 'payment.settlement',
        invoiceNumber: $invoice->invoice_number,
        providerPaymentId: 'pay-activate-001',
        outcome: PaymentOutcome::Succeeded,
        amountIdr: $invoice->amount_idr,
        currency: 'IDR',
        safeMetadata: ['transaction_status' => 'settlement'],
    );

    $first = app(RecordVerifiedPayment::class)->handle($event);
    $second = app(RecordVerifiedPayment::class)->handle($event);

    expect($first->status)->toBe('processed')
        ->and($second->status)->toBe('duplicate')
        ->and($workspace['tenant']->fresh()->status)->toBe('active')
        ->and(SubscriptionPayment::query()->where('tenant_id', $workspace['tenant']->getKey())->count())->toBe(1);

    $audit = PlatformAuditEvent::query()
        ->where('event_type', 'subscription.payment_verified')
        ->where('subject_id', $invoice->getKey())
        ->firstOrFail();

    expect($audit->after_values['tenant_activated'])->toBeTrue()
        ->and($audit->after_values['tenant_status'])->toBe('active');
});

test('pending, failed, mismatched, and invalid webhook events never activate a pending tenant', function () {
    $workspace = createPendingOnboardedWorkspace('negative-payment');
    $planVersion = activationPlanVersion(['trial_days' => 0]);

    $invoice = app(CreateSubscriptionInvoice::class)->handle(
        $workspace['tenant'],
        $workspace['owner'],
        $planVersion,
        BillingInterval::Monthly,
        'inv-negative-1',
    );

    $pendingResult = app(RecordVerifiedPayment::class)->handle(new VerifiedPaymentEvent(
        providerCode: 'midtrans',
        eventId: 'evt-pending-001',
        eventType: 'payment.pending',
        invoiceNumber: $invoice->invoice_number,
        providerPaymentId: 'pay-pending-001',
        outcome: PaymentOutcome::Pending,
        amountIdr: $invoice->amount_idr,
        currency: 'IDR',
        safeMetadata: [],
    ));

    $failedResult = app(RecordVerifiedPayment::class)->handle(new VerifiedPaymentEvent(
        providerCode: 'midtrans',
        eventId: 'evt-failed-001',
        eventType: 'payment.failed',
        invoiceNumber: $invoice->invoice_number,
        providerPaymentId: 'pay-failed-001',
        outcome: PaymentOutcome::Failed,
        amountIdr: $invoice->amount_idr,
        currency: 'IDR',
        safeMetadata: [],
    ));

    $mismatchResult = app(RecordVerifiedPayment::class)->handle(new VerifiedPaymentEvent(
        providerCode: 'midtrans',
        eventId: 'evt-mismatch-001',
        eventType: 'payment.settlement',
        invoiceNumber: $invoice->invoice_number,
        providerPaymentId: 'pay-mismatch-001',
        outcome: PaymentOutcome::Succeeded,
        amountIdr: $invoice->amount_idr - 1,
        currency: 'IDR',
        safeMetadata: [],
    ));

    expect($pendingResult->status)->toBe('pending')
        ->and($failedResult->status)->toBe('failed')
        ->and($mismatchResult->status)->toBe('amount_or_currency_mismatch')
        ->and($workspace['tenant']->fresh()->status)->toBe('pending')
        ->and(SubscriptionPayment::query()->where('tenant_id', $workspace['tenant']->getKey())->count())->toBe(0);

    // Invalid webhook signature with configured midtrans secrets returns 401
    config([
        'subscription.provider' => 'midtrans',
        'subscription.midtrans.server_key' => 'SB-Mid-server-test-key',
        'subscription.midtrans.signature_secret' => 'SB-Mid-signature-secret',
    ]);

    $this->postJson(route('billing.webhooks.receive', ['providerCode' => 'midtrans']), [
        'order_id' => $invoice->invoice_number,
        'status_code' => '200',
        'gross_amount' => (string) $invoice->amount_idr.'.00',
        'transaction_status' => 'settlement',
        'signature_key' => 'forged-invalid-signature',
    ])->assertStatus(401);

    expect($workspace['tenant']->fresh()->status)->toBe('pending');
});

test('suspended and archived tenants are never reactivated by trial or verified payment', function () {
    foreach (['suspended', 'archived'] as $status) {
        $workspace = createPendingOnboardedWorkspace('ineligible-'.$status);
        $workspace['tenant']->forceFill(['status' => $status])->save();
        $planVersion = activationPlanVersion();

        expect(fn () => app(StartSubscriptionTrial::class)->handle(
            $workspace['tenant']->fresh(),
            $workspace['owner'],
            $planVersion,
            BillingInterval::Monthly,
        ))->toThrow(ValidationException::class);

        $invoice = app(CreateSubscriptionInvoice::class)->handle(
            $workspace['tenant'],
            $workspace['owner'],
            $planVersion,
            BillingInterval::Monthly,
            'inv-'.$status.'-1',
        );

        app(RecordVerifiedPayment::class)->handle(new VerifiedPaymentEvent(
            providerCode: 'midtrans',
            eventId: 'evt-'.$status.'-1',
            eventType: 'payment.settlement',
            invoiceNumber: $invoice->invoice_number,
            providerPaymentId: 'pay-'.$status.'-1',
            outcome: PaymentOutcome::Succeeded,
            amountIdr: $invoice->amount_idr,
            currency: 'IDR',
            safeMetadata: [],
        ));

        expect(Tenant::query()->findOrFail($workspace['tenant']->getKey())->status)->toBe($status);
    }
});
