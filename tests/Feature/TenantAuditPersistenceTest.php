<?php

use App\Core\Audit\Enums\TenantAuditEventName;
use App\Core\Audit\TenantAuditLogger;
use App\Core\Tenancy\Actions\AcceptTenantInvitation;
use App\Core\Tenancy\Actions\CreateTenantInvitation;
use App\Core\Tenancy\Actions\OnboardTenantWorkspace;
use App\Core\Tenancy\Actions\ResendTenantInvitation;
use App\Core\Tenancy\Actions\RevokeTenantInvitation;
use App\Core\Tenancy\TenantContext;
use App\Models\Core\Audit\Models\TenantAuditEvent;
use App\Models\Core\Authorization\Models\Permission;
use App\Models\Core\Authorization\Models\TenantRole;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\Platform\Models\Plan;
use App\Models\User;
use App\Modules\Subscription\Actions\CreateSubscriptionInvoice;
use App\Modules\Subscription\Actions\RecordVerifiedPayment;
use App\Modules\Subscription\Actions\StartSubscriptionTrial;
use App\Modules\Subscription\Data\VerifiedPaymentEvent;
use App\Modules\Subscription\Enums\BillingInterval;
use App\Modules\Subscription\Enums\PaymentOutcome;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

test('onboarding, trial activation, and verified payment record accurate tenant-scoped audit events including system actor', function () {
    $owner = User::factory()->create(['email_verified_at' => now()]);
    $ws = app(OnboardTenantWorkspace::class)->handle(
        actor: $owner,
        name: 'Audit Cafe',
        slug: 'audit-cafe',
        branchName: 'Cabang Utama',
        branchCode: 'AC-01',
        idempotencyKey: 'audit-onboard-1',
    );
    $tenant = $ws['tenant'];

    $events = TenantAuditEvent::query()->where('tenant_id', $tenant->getKey())->pluck('event_name')->all();
    expect($events)->toContain('tenant.onboarding.completed', 'tenant.owner.created');

    $plan = Plan::query()->create(['name' => 'Audit Plan', 'slug' => 'audit-plan', 'status' => 'active']);
    $version = $plan->versions()->create([
        'version' => 1,
        'status' => 'published',
        'display_name' => 'Audit Plan',
        'description' => 'Audit test plan',
        'monthly_price_idr' => 100000,
        'yearly_price_idr' => 1000000,
        'module_codes' => ['inventory', 'point_of_sales'],
        'entitlements' => ['inventory.basic' => true, 'point_of_sales.checkout' => true],
        'limits' => [],
        'trial_days' => 14,
        'sort_order' => 0,
        'is_featured' => false,
        'cta_label' => 'Pilih',
        'published_at' => now(),
        'sellable_at' => now(),
    ]);

    app(StartSubscriptionTrial::class)->handle($tenant, $owner, $version, BillingInterval::Monthly);

    $eventsAfterTrial = TenantAuditEvent::query()->where('tenant_id', $tenant->getKey())->pluck('event_name')->all();
    expect($eventsAfterTrial)->toContain('tenant.subscription.trial_started', 'tenant.activation.approved');

    // System actor payment verification event
    $invoice = app(CreateSubscriptionInvoice::class)->handle($tenant->fresh(), $owner, $version, BillingInterval::Monthly, 'audit-inv-1');
    app(RecordVerifiedPayment::class)->handle(new VerifiedPaymentEvent(
        providerCode: 'midtrans',
        eventId: 'audit-evt-pay-1',
        eventType: 'payment.settlement',
        invoiceNumber: $invoice->invoice_number,
        providerPaymentId: 'audit-pay-1',
        outcome: PaymentOutcome::Succeeded,
        amountIdr: $invoice->amount_idr,
        currency: 'IDR',
        safeMetadata: [],
    ));

    $paymentEvent = TenantAuditEvent::query()
        ->where('tenant_id', $tenant->getKey())
        ->where('event_name', 'tenant.subscription.payment_verified')
        ->firstOrFail();

    expect($paymentEvent->actor_user_id)->toBeNull()
        ->and($paymentEvent->actor_membership_id)->toBeNull()
        ->and($paymentEvent->metadata['actor_type'])->toBe('system');
});

test('invitation lifecycle records audit events without leaking tokens or hashes and keeps tenant isolation', function () {
    Notification::fake();
    $ownerA = User::factory()->create(['email_verified_at' => now()]);
    $ownerB = User::factory()->create(['email_verified_at' => now()]);
    $invitee = User::factory()->create(['email' => 'audited@example.com', 'email_verified_at' => now()]);

    $wsA = app(OnboardTenantWorkspace::class)->handle($ownerA, 'Tenant A', 'audit-tenant-a', 'Cabang A', 'TA-01', 'audit-ta-1');
    $wsB = app(OnboardTenantWorkspace::class)->handle($ownerB, 'Tenant B', 'audit-tenant-b', 'Cabang B', 'TB-01', 'audit-tb-1');
    $wsA['tenant']->forceFill(['status' => 'active'])->save();

    $cashierRole = TenantRole::factory()->for($wsA['tenant'])->branchScoped()->create(['slug' => 'cashier', 'status' => 'active']);
    $posRead = Permission::query()->where('code', 'pos.read')->where('scope', 'branch')->firstOrFail();
    $cashierRole->permissions()->attach($posRead->getKey(), ['tenant_id' => $wsA['tenant']->getKey(), 'role_scope' => 'branch']);

    $context = app(TenantContext::class);
    $context->resolveTenant($wsA['tenant']->fresh(), $wsA['membership'], $ownerA);

    $created = app(CreateTenantInvitation::class)->handle($context, 'audited@example.com', $cashierRole->getKey(), $wsA['branch']->getKey());
    $resent = app(ResendTenantInvitation::class)->handle($context, $created['invitation']);
    app(AcceptTenantInvitation::class)->handle($invitee, $resent['raw_token']);

    $revokedSeed = app(CreateTenantInvitation::class)->handle($context, 'revoked@example.com', $cashierRole->getKey(), $wsA['branch']->getKey());
    app(RevokeTenantInvitation::class)->handle($context, $revokedSeed['invitation']);

    $tenantAEvents = TenantAuditEvent::query()->where('tenant_id', $wsA['tenant']->getKey())->get();
    $names = $tenantAEvents->pluck('event_name')->all();

    expect($names)->toContain(
        'tenant.invitation.created',
        'tenant.invitation.resent',
        'tenant.invitation.accepted',
        'tenant.invitation.revoked',
        'tenant.membership.created',
        'tenant.branch_role_assignment.created',
    );

    // Ensure raw tokens / hashes never appear in audit payload
    $serialized = $tenantAEvents->toJson();
    expect($serialized)->not->toContain($created['raw_token'])
        ->and($serialized)->not->toContain($resent['raw_token'])
        ->and($serialized)->not->toContain('token_hash');

    // Cross-tenant isolation: Tenant B does not contain any Tenant A invitation events
    expect(TenantAuditEvent::query()
        ->where('tenant_id', $wsB['tenant']->getKey())
        ->where('event_name', 'like', 'tenant.invitation.%')
        ->count())->toBe(0);

    // Cross-tenant actor membership rejected
    expect(fn () => app(TenantAuditLogger::class)->record(
        tenantId: (int) $wsA['tenant']->getKey(),
        event: TenantAuditEventName::InvitationRevoked,
        subjectType: Tenant::class,
        subjectId: (int) $wsA['tenant']->getKey(),
        actorUserId: (int) $ownerB->getKey(),
        actorMembershipId: (int) $wsB['membership']->getKey(),
    ))->toThrow(InvalidArgumentException::class);
});

test('secret redaction strips sensitive keys and rolled back transaction leaves no audit rows', function () {
    $owner = User::factory()->create(['email_verified_at' => now()]);
    $ws = app(OnboardTenantWorkspace::class)->handle($owner, 'Redact Cafe', 'redact-cafe', 'Main', 'RC-01', 'redact-1');

    $event = app(TenantAuditLogger::class)->record(
        tenantId: (int) $ws['tenant']->getKey(),
        event: TenantAuditEventName::OnboardingCompleted,
        subjectType: Tenant::class,
        subjectId: (int) $ws['tenant']->getKey(),
        actorUserId: (int) $owner->getKey(),
        metadata: [
            'safe_key' => 'ok',
            'raw_token' => 'secret-token',
            'password' => 'secret-pass',
            'api_key' => 'secret-api',
            'authorization' => 'Bearer xyz',
        ],
    );

    expect($event->metadata)->toBe(['safe_key' => 'ok']);

    $countBefore = TenantAuditEvent::query()->where('tenant_id', $ws['tenant']->getKey())->count();

    try {
        DB::transaction(function () use ($ws, $owner): void {
            app(TenantAuditLogger::class)->record(
                tenantId: (int) $ws['tenant']->getKey(),
                event: TenantAuditEventName::InvitationCreated,
                subjectType: Tenant::class,
                subjectId: (int) $ws['tenant']->getKey(),
                actorUserId: (int) $owner->getKey(),
            );
            throw new RuntimeException('Simulated rollback');
        });
    } catch (RuntimeException) {
        // expected
    }

    expect(TenantAuditEvent::query()->where('tenant_id', $ws['tenant']->getKey())->count())->toBe($countBefore);
});

