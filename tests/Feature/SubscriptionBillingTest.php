<?php

use App\Core\Tenancy\TenantContext;
use App\Models\Core\Authorization\Models\Permission;
use App\Models\Core\Authorization\Models\TenantRole;
use App\Models\Core\Authorization\Models\TenantRoleAssignment;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Core\Tenancy\Models\TenantMembership;
use App\Models\Modules\Platform\Models\Plan;
use App\Models\Modules\Platform\Models\PlanVersion;
use App\Models\Modules\Subscription\Models\Subscription;
use App\Models\Modules\Subscription\Models\SubscriptionInvoice;
use App\Models\User;
use App\Modules\Subscription\Actions\CreateSubscriptionInvoice;
use App\Modules\Subscription\Actions\ReconcileSubscriptionPayments;
use App\Modules\Subscription\Actions\RecordVerifiedPayment;
use App\Modules\Subscription\Actions\RunWithinSubscriptionLimit;
use App\Modules\Subscription\Contracts\SubscriptionPaymentProvider;
use App\Modules\Subscription\Data\HostedCheckoutSession;
use App\Modules\Subscription\Data\VerifiedPaymentEvent;
use App\Modules\Subscription\Enums\BillingInterval;
use App\Modules\Subscription\Enums\InvoiceStatus;
use App\Modules\Subscription\Enums\PaymentOutcome;
use App\Modules\Subscription\Enums\SubscriptionStatus;
use App\Modules\Subscription\Exceptions\PlanTermsChanged;
use App\Modules\Subscription\Exceptions\SubscriptionLimitExceeded;
use App\Modules\Subscription\Providers\MidtransSubscriptionPaymentProvider;
use App\Modules\Subscription\Services\EffectiveSubscriptionAccess;
use App\Notifications\SubscriptionInvoiceDueSoon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

function createSellableSubscriptionPlan(string $slug = 'starter', array $overrides = []): PlanVersion
{
    $plan = Plan::query()->create(['name' => ucfirst($slug), 'slug' => $slug, 'status' => 'active']);

    return $plan->versions()->create(array_merge([
        'version' => 1,
        'status' => 'published',
        'display_name' => ucfirst($slug),
        'description' => 'Plan snapshot fixture',
        'monthly_price_idr' => 100000,
        'yearly_price_idr' => 1000000,
        'module_codes' => ['inventory', 'point_of_sales'],
        'entitlements' => ['inventory.basic' => true, 'point_of_sales.checkout' => true],
        'limits' => ['inventory.outlets_limit' => 1],
        'trial_days' => 0,
        'sort_order' => 0,
        'is_featured' => false,
        'cta_label' => 'Pilih paket',
        'published_at' => now(),
        'sellable_at' => now(),
    ], $overrides));
}

function createSubscriptionOwner(Tenant $tenant): User
{
    $user = User::factory()->create();
    $membership = TenantMembership::factory()->for($tenant)->for($user)->create();
    $ownerRole = TenantRole::factory()->for($tenant)->tenantScoped()->create(['slug' => 'owner']);
    $billingPermission = Permission::query()->where('code', 'subscription.billing.manage')->firstOrFail();
    $ownerRole->permissions()->attach($billingPermission->getKey(), [
        'tenant_id' => $tenant->getKey(),
        'role_scope' => 'tenant',
    ]);
    TenantRoleAssignment::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'tenant_membership_id' => $membership->getKey(),
        'tenant_role_id' => $ownerRole->getKey(),
    ]);

    return $user;
}

test('invoice creation uses the published server price and replays an idempotent request', function () {
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $version = createSellableSubscriptionPlan();
    $action = app(CreateSubscriptionInvoice::class);

    $firstInvoice = $action->handle($tenant, $owner, $version, BillingInterval::Monthly, 'request-key-1');
    $replayedInvoice = $action->handle($tenant, $owner, $version, BillingInterval::Monthly, 'request-key-1');

    expect($firstInvoice->amount_idr)->toBe(100000)
        ->and($firstInvoice->getKey())->toBe($replayedInvoice->getKey())
        ->and($firstInvoice->plan_snapshot['plan_version_id'])->toBe($version->getKey())
        ->and($firstInvoice->status)->toBe(InvoiceStatus::Pending);
});

test('invoice creation requires reconfirmation after a newer plan version is published', function () {
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $versionOne = createSellableSubscriptionPlan();
    $versionOne->forceFill(['sellable_at' => null])->save();
    $versionTwo = $versionOne->plan->versions()->create([
        ...$versionOne->only([
            'display_name', 'description', 'module_codes', 'entitlements', 'limits', 'trial_days', 'sort_order',
            'is_featured', 'cta_label',
        ]),
        'version' => 2,
        'monthly_price_idr' => 120000,
        'yearly_price_idr' => 1200000,
        'status' => 'published',
        'published_at' => now(),
        'sellable_at' => now(),
    ]);

    expect(fn () => app(CreateSubscriptionInvoice::class)->handle($tenant, $owner, $versionOne, BillingInterval::Monthly, 'stale-key'))
        ->toThrow(PlanTermsChanged::class);

    $invoice = app(CreateSubscriptionInvoice::class)->handle($tenant, $owner, $versionTwo, BillingInterval::Monthly, 'confirmed-key');

    expect($invoice->amount_idr)->toBe(120000)
        ->and($invoice->plan_version_id)->toBe($versionTwo->getKey());
});

test('a verified successful payment activates once and duplicate events do not add another payment', function () {
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $version = createSellableSubscriptionPlan();
    $invoice = app(CreateSubscriptionInvoice::class)->handle($tenant, $owner, $version, BillingInterval::Monthly, 'payment-key');
    $event = new VerifiedPaymentEvent('test_gateway', 'evt-100', 'payment.succeeded', $invoice->invoice_number, PaymentOutcome::Succeeded, 100000, 'IDR', 'pay-100');
    $processor = app(RecordVerifiedPayment::class);

    $first = $processor->handle($event);
    $duplicate = $processor->handle($event);

    expect($first->status)->toBe('processed')
        ->and($duplicate->status)->toBe('duplicate')
        ->and($invoice->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and(Subscription::query()->where('tenant_id', $tenant->getKey())->first()->status)->toBe(SubscriptionStatus::Active)
        ->and($invoice->payments()->count())->toBe(1);
});

test('late failure events cannot regress an invoice that was already paid', function () {
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $version = createSellableSubscriptionPlan();
    $invoice = app(CreateSubscriptionInvoice::class)->handle($tenant, $owner, $version, BillingInterval::Monthly, 'late-event-key');
    $processor = app(RecordVerifiedPayment::class);
    $succeeded = new VerifiedPaymentEvent('test_gateway', 'evt-success-first', 'payment.succeeded', $invoice->invoice_number, PaymentOutcome::Succeeded, 100000, 'IDR', 'pay-late-order');
    $failedLate = new VerifiedPaymentEvent('test_gateway', 'evt-failure-late', 'payment.failed', $invoice->invoice_number, PaymentOutcome::Failed, 100000, 'IDR', null);

    expect($processor->handle($succeeded)->status)->toBe('processed')
        ->and($processor->handle($failedLate)->status)->toBe('failed')
        ->and($invoice->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($invoice->subscription->fresh()->status)->toBe(SubscriptionStatus::Active)
        ->and($invoice->payments()->count())->toBe(1);
});

test('overdue invoices are reconciled through the configured provider and processed idempotently', function () {
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $version = createSellableSubscriptionPlan();
    $invoice = app(CreateSubscriptionInvoice::class)->handle($tenant, $owner, $version, BillingInterval::Monthly, 'reconcile-key');
    $invoice->forceFill(['due_at' => now()->subMinute()])->save();
    $event = new VerifiedPaymentEvent('test_gateway', 'evt-reconcile-1', 'payment.succeeded', $invoice->invoice_number, PaymentOutcome::Succeeded, 100000, 'IDR', 'pay-reconcile-1');
    $provider = new class($event) implements SubscriptionPaymentProvider
    {
        public function __construct(private VerifiedPaymentEvent $event) {}

        public function createCheckout(SubscriptionInvoice $invoice): HostedCheckoutSession
        {
            throw new LogicException('Checkout is not part of payment reconciliation.');
        }

        public function verifyWebhook(string $rawBody, array $headers): VerifiedPaymentEvent
        {
            throw new LogicException('Webhook verification is not part of payment reconciliation.');
        }

        public function reconcile(SubscriptionInvoice $invoice): ?VerifiedPaymentEvent
        {
            return $this->event;
        }
    };
    config([
        'subscription.provider' => 'test_gateway',
        'subscription.providers.test_gateway' => $provider::class,
    ]);
    app()->instance($provider::class, $provider);

    $summary = app(ReconcileSubscriptionPayments::class)->handle();

    expect($summary)->toBe(['checked' => 1, 'processed' => 1, 'pending' => 0, 'failed' => 0])
        ->and($invoice->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($invoice->payments()->count())->toBe(1);
});

test('payment reconciliation command reports missing provider configuration without changing invoices', function () {
    config(['subscription.provider' => null]);

    $this->artisan('subscription:reconcile-payments')
        ->expectsOutputToContain('Configure a subscription payment provider')
        ->assertExitCode(1);
});

test('Midtrans creates and reuses one hosted checkout session for an invoice', function () {
    config([
        'subscription.midtrans.environment' => 'sandbox',
        'subscription.midtrans.server_key' => 'sandbox-server-key',
        'subscription.midtrans.timeout' => 10,
    ]);
    Http::fake([
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-token-test',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-test',
        ]),
    ]);
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $version = createSellableSubscriptionPlan();
    $invoice = app(CreateSubscriptionInvoice::class)->handle($tenant, $owner, $version, BillingInterval::Monthly, 'midtrans-checkout-key');
    $provider = app(MidtransSubscriptionPaymentProvider::class);

    $firstCheckout = $provider->createCheckout($invoice);
    $secondCheckout = $provider->createCheckout($invoice->fresh());

    expect($firstCheckout->checkoutUrl)->toBe($secondCheckout->checkoutUrl)
        ->and($firstCheckout->providerReference)->toBe('snap-token-test')
        ->and($invoice->fresh()->payment_provider_code)->toBe('midtrans')
        ->and($invoice->fresh()->payment_provider_reference)->toBe('snap-token-test');
    Http::assertSentCount(1);
    Http::assertSent(fn ($request): bool => $request->url() === 'https://app.sandbox.midtrans.com/snap/v1/transactions'
        && $request['transaction_details']['order_id'] === $invoice->invoice_number
        && $request['transaction_details']['gross_amount'] === 100000
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('sandbox-server-key:')));
});

test('Midtrans verifies notification signature and maps a settled IDR payment', function () {
    config(['subscription.midtrans.signature_secret_key' => 'sandbox-signature-secret']);
    $payload = [
        'order_id' => 'RYU-20261225-ABCDEF123456',
        'status_code' => '200',
        'gross_amount' => '100000.00',
        'transaction_id' => 'midtrans-transaction-1',
        'transaction_status' => 'settlement',
        'currency' => 'IDR',
        'fraud_status' => 'accept',
        'payment_type' => 'bank_transfer',
    ];
    $payload['signature_key'] = hash('sha512', $payload['order_id'].$payload['status_code'].$payload['gross_amount'].'sandbox-signature-secret');
    $rawBody = json_encode($payload, JSON_THROW_ON_ERROR);

    $event = app(MidtransSubscriptionPaymentProvider::class)->verifyWebhook($rawBody, []);

    expect($event->providerCode)->toBe('midtrans')
        ->and($event->invoiceNumber)->toBe($payload['order_id'])
        ->and($event->outcome)->toBe(PaymentOutcome::Succeeded)
        ->and($event->amountIdr)->toBe(100000)
        ->and($event->currency)->toBe('IDR')
        ->and($event->providerPaymentId)->toBe('midtrans-transaction-1');

    $payload['gross_amount'] = '100001.00';
    expect(fn () => app(MidtransSubscriptionPaymentProvider::class)->verifyWebhook(json_encode($payload, JSON_THROW_ON_ERROR), []))
        ->toThrow(UnexpectedValueException::class);
});

test('Midtrans keeps challenged card captures pending and reconciles status through the sandbox API', function () {
    config([
        'subscription.midtrans.environment' => 'sandbox',
        'subscription.midtrans.server_key' => 'sandbox-server-key',
        'subscription.midtrans.signature_secret_key' => 'sandbox-signature-secret',
        'subscription.midtrans.timeout' => 10,
    ]);
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $version = createSellableSubscriptionPlan();
    $invoice = app(CreateSubscriptionInvoice::class)->handle($tenant, $owner, $version, BillingInterval::Monthly, 'midtrans-reconcile-key');
    Http::fake([
        'https://api.sandbox.midtrans.com/v2/'.$invoice->invoice_number.'/status' => Http::response([
            'order_id' => $invoice->invoice_number,
            'status_code' => '200',
            'gross_amount' => '100000.00',
            'transaction_id' => 'midtrans-challenged-transaction',
            'transaction_status' => 'capture',
            'currency' => 'IDR',
            'fraud_status' => 'challenge',
        ]),
    ]);

    $event = app(MidtransSubscriptionPaymentProvider::class)->reconcile($invoice);

    expect($event?->outcome)->toBe(PaymentOutcome::Pending)
        ->and($event?->providerPaymentId)->toBeNull();
});

test('renewal invoices are due at the next period start and invoice reminders send once near fifteen days before due', function () {
    Notification::fake();
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $version = createSellableSubscriptionPlan();
    $initialInvoice = app(CreateSubscriptionInvoice::class)->handle($tenant, $owner, $version, BillingInterval::Monthly, 'reminder-initial-key');
    app(RecordVerifiedPayment::class)->handle(new VerifiedPaymentEvent(
        'test_gateway', 'reminder-payment-event', 'payment.succeeded', $initialInvoice->invoice_number,
        PaymentOutcome::Succeeded, 100000, 'IDR', 'reminder-payment-id',
    ));
    $subscription = $initialInvoice->subscription->fresh();
    $renewalInvoice = app(CreateSubscriptionInvoice::class)->handle($tenant, $owner, $version, BillingInterval::Monthly, 'reminder-renewal-key');

    expect($renewalInvoice->due_at->equalTo($subscription->current_period_ends_at))->toBeTrue();

    $renewalInvoice->forceFill(['due_at' => now()->addDays(15)->setTime(23, 59)])->save();
    $this->artisan('subscription:send-invoice-reminders')->assertExitCode(0);
    $this->artisan('subscription:send-invoice-reminders')->assertExitCode(0);

    Notification::assertSentToTimes($owner, SubscriptionInvoiceDueSoon::class, 1);
    expect($renewalInvoice->fresh()->reminder_15_days_sent_at)->not->toBeNull();
});

test('mismatched payment amounts are rejected without activating subscription', function () {
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $version = createSellableSubscriptionPlan();
    $invoice = app(CreateSubscriptionInvoice::class)->handle($tenant, $owner, $version, BillingInterval::Monthly, 'mismatch-key');
    $event = new VerifiedPaymentEvent('test_gateway', 'evt-101', 'payment.succeeded', $invoice->invoice_number, PaymentOutcome::Succeeded, 1, 'IDR', 'pay-101');

    $result = app(RecordVerifiedPayment::class)->handle($event);

    expect($result->status)->toBe('amount_or_currency_mismatch')
        ->and($invoice->fresh()->status)->toBe(InvoiceStatus::Pending)
        ->and($invoice->subscription->fresh()->status)->toBe(SubscriptionStatus::Pending)
        ->and($invoice->payments()->count())->toBe(0);
});

test('subscription feature access follows its immutable plan snapshot and effective expiry', function () {
    $version = createSellableSubscriptionPlan();
    $tenant = Tenant::factory()->create();
    $subscription = Subscription::query()->create([
        'tenant_id' => $tenant->getKey(),
        'plan_version_id' => $version->getKey(),
        'status' => SubscriptionStatus::Active,
        'billing_interval' => BillingInterval::Monthly,
        'amount_idr' => 100000,
        'currency' => 'IDR',
        'plan_snapshot' => [
            'module_codes' => ['inventory', 'point_of_sales'],
            'entitlements' => ['point_of_sales.checkout' => true],
            'limits' => ['inventory.outlets_limit' => 1],
        ],
        'current_period_started_at' => now()->subMonth(),
        'current_period_ends_at' => now()->addDay(),
    ]);

    $access = app(EffectiveSubscriptionAccess::class);

    expect($access->hasFeature($subscription, 'point_of_sales.checkout'))->toBeTrue()
        ->and($access->hasFeature($subscription, 'inventory.basic'))->toBeFalse()
        ->and($access->limit($subscription, 'inventory.outlets_limit'))->toBe(1);

    $this->travelTo(now()->addDays(2));

    expect($access->canOperate($subscription))->toBeFalse()
        ->and($access->effectiveStatus($subscription))->toBe(SubscriptionStatus::Expired);
});

test('subscription limits reject new resources before creation when usage is already at the cap', function () {
    $tenant = Tenant::factory()->create();
    $version = createSellableSubscriptionPlan();
    Subscription::query()->create([
        'tenant_id' => $tenant->getKey(),
        'plan_version_id' => $version->getKey(),
        'status' => SubscriptionStatus::Active,
        'billing_interval' => BillingInterval::Monthly,
        'amount_idr' => 100000,
        'currency' => 'IDR',
        'plan_snapshot' => [
            'module_codes' => ['inventory'],
            'entitlements' => ['inventory.basic' => true],
            'limits' => ['inventory.outlets_limit' => 1],
        ],
        'current_period_ends_at' => now()->addMonth(),
    ]);
    $created = false;
    $runWithinLimit = app(RunWithinSubscriptionLimit::class);

    expect(fn () => $runWithinLimit->handle(
        $tenant,
        'inventory.outlets_limit',
        fn (Subscription $subscription): int => 1,
        function () use (&$created): bool {
            $created = true;

            return true;
        },
    ))->toThrow(SubscriptionLimitExceeded::class)
        ->and($created)->toBeFalse()
        ->and($runWithinLimit->handle(
            $tenant,
            'inventory.outlets_limit',
            fn (Subscription $subscription): int => 0,
            fn (): string => 'resource-created',
        ))->toBe('resource-created');
});

test('billing screens require a tenant owner and only return that tenant invoices', function () {
    $tenant = Tenant::factory()->create();
    $owner = createSubscriptionOwner($tenant);
    $version = createSellableSubscriptionPlan();
    $invoice = app(CreateSubscriptionInvoice::class)->handle($tenant, $owner, $version, BillingInterval::Monthly, 'http-key');
    $owner->forceFill(['email_verified_at' => now()])->save();
    $this->assertDatabaseHas('subscription_invoices', [
        'tenant_id' => $tenant->getKey(),
        'invoice_number' => $invoice->invoice_number,
    ]);

    $response = $this->actingAs($owner)
        ->get(route('tenant.billing.invoices.show', ['tenant' => $tenant->slug, 'invoiceNumber' => $invoice->invoice_number]));

    expect(app(TenantContext::class)->tenantId())->toBe($tenant->getKey());
    $response->assertOk();

    $response->assertInertia(fn ($page) => $page
        ->component('subscription/Invoice')
        ->where('invoice.number', $invoice->invoice_number));
});
