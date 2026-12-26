<?php

use App\Core\Tenancy\Actions\OnboardTenantWorkspace;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\Platform\Models\Plan;
use App\Models\Modules\Subscription\Models\Subscription;
use App\Models\Modules\Subscription\Models\SubscriptionPayment;
use App\Models\User;
use App\Modules\Subscription\Actions\CreateSubscriptionInvoice;
use App\Modules\Subscription\Actions\RecordVerifiedPayment;
use App\Modules\Subscription\Actions\StartSubscriptionTrial;
use App\Modules\Subscription\Data\VerifiedPaymentEvent;
use App\Modules\Subscription\Enums\BillingInterval;
use App\Modules\Subscription\Enums\PaymentOutcome;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

test('concurrent trial activation requests create one subscription and activate the tenant once', function () {
    if (! function_exists('pcntl_fork')) {
        $this->markTestSkipped('The approved MariaDB concurrency gate requires pcntl.');
    }

    $owner = User::factory()->create(['email_verified_at' => now()]);
    $workspace = app(OnboardTenantWorkspace::class)->handle(
        actor: $owner,
        name: 'Concurrent Trial Cafe',
        slug: 'concurrent-trial-cafe',
        branchName: 'Cabang Utama',
        branchCode: 'CT-01',
        idempotencyKey: 'concurrent-trial-onboard-1',
    );
    $plan = Plan::query()->create(['name' => 'Trial Plan', 'slug' => 'concurrent-trial-plan', 'status' => 'active']);
    $version = $plan->versions()->create([
        'version' => 1,
        'status' => 'published',
        'display_name' => 'Trial Plan',
        'description' => 'Concurrent trial fixture',
        'monthly_price_idr' => 100000,
        'yearly_price_idr' => 1000000,
        'module_codes' => ['inventory', 'point_of_sales'],
        'entitlements' => ['inventory.basic' => true, 'point_of_sales.checkout' => true],
        'limits' => [],
        'trial_days' => 14,
        'sort_order' => 0,
        'is_featured' => false,
        'cta_label' => 'Trial',
        'published_at' => now(),
        'sellable_at' => now(),
    ]);

    $tenantId = (int) $workspace['tenant']->getKey();
    $ownerId = (int) $owner->getKey();
    $versionId = (int) $version->getKey();
    $barrier = [];
    $children = [];

    for ($index = 0; $index < 2; $index++) {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        expect($pair)->not->toBeFalse();
        $pid = pcntl_fork();
        expect($pid)->toBeGreaterThanOrEqual(0);

        if ($pid === 0) {
            fclose($pair[0]);
            try {
                fread($pair[1], 1);
                DB::purge();
                $freshTenant = Tenant::query()->findOrFail($tenantId);
                $freshOwner = User::query()->findOrFail($ownerId);
                $freshVersion = $version->newQuery()->findOrFail($versionId);
                app(StartSubscriptionTrial::class)->handle($freshTenant, $freshOwner, $freshVersion, BillingInterval::Monthly);
                fwrite($pair[1], "activated\n");
                fclose($pair[1]);
                exit(0);
            } catch (ValidationException) {
                fwrite($pair[1], "rejected\n");
                fclose($pair[1]);
                exit(0);
            } catch (Throwable $exception) {
                fwrite($pair[1], 'error:'.get_class($exception).':'.$exception->getMessage()."\n");
                fclose($pair[1]);
                exit(1);
            }
        }

        fclose($pair[1]);
        $barrier[] = $pair[0];
        $children[] = $pid;
    }

    foreach ($barrier as $socket) {
        fwrite($socket, 'x');
    }
    $results = array_map(static fn ($socket): string => trim((string) stream_get_contents($socket)), $barrier);
    foreach ($barrier as $socket) {
        fclose($socket);
    }
    foreach ($children as $pid) {
        pcntl_waitpid($pid, $status);
        expect(pcntl_wifexited($status) && pcntl_wexitstatus($status) === 0)->toBeTrue(implode(' | ', $results));
    }

    expect(count(array_filter($results, static fn (string $r): bool => $r === 'activated')))->toBe(1)
        ->and(count(array_filter($results, static fn (string $r): bool => $r === 'rejected')))->toBe(1)
        ->and(Tenant::query()->findOrFail($tenantId)->status)->toBe('active')
        ->and(Subscription::query()->where('tenant_id', $tenantId)->count())->toBe(1);
});

test('concurrent duplicate verified payment webhooks record one payment and activate the tenant once', function () {
    if (! function_exists('pcntl_fork')) {
        $this->markTestSkipped('The approved MariaDB concurrency gate requires pcntl.');
    }

    $owner = User::factory()->create(['email_verified_at' => now()]);
    $workspace = app(OnboardTenantWorkspace::class)->handle(
        actor: $owner,
        name: 'Concurrent Payment Cafe',
        slug: 'concurrent-payment-cafe',
        branchName: 'Cabang Utama',
        branchCode: 'CP-01',
        idempotencyKey: 'concurrent-payment-onboard-1',
    );
    $plan = Plan::query()->create(['name' => 'Paid Plan', 'slug' => 'concurrent-paid-plan', 'status' => 'active']);
    $version = $plan->versions()->create([
        'version' => 1,
        'status' => 'published',
        'display_name' => 'Paid Plan',
        'description' => 'Concurrent payment fixture',
        'monthly_price_idr' => 150000,
        'yearly_price_idr' => 1500000,
        'module_codes' => ['inventory', 'point_of_sales'],
        'entitlements' => ['inventory.basic' => true, 'point_of_sales.checkout' => true],
        'limits' => [],
        'trial_days' => 0,
        'sort_order' => 0,
        'is_featured' => false,
        'cta_label' => 'Pilih',
        'published_at' => now(),
        'sellable_at' => now(),
    ]);
    $invoice = app(CreateSubscriptionInvoice::class)->handle(
        $workspace['tenant'],
        $owner,
        $version,
        BillingInterval::Monthly,
        'concurrent-invoice-key-1',
    );

    $tenantId = (int) $workspace['tenant']->getKey();
    $invoiceNumber = $invoice->invoice_number;
    $amountIdr = $invoice->amount_idr;
    $barrier = [];
    $children = [];

    for ($index = 0; $index < 2; $index++) {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        expect($pair)->not->toBeFalse();
        $pid = pcntl_fork();
        expect($pid)->toBeGreaterThanOrEqual(0);

        if ($pid === 0) {
            fclose($pair[0]);
            try {
                fread($pair[1], 1);
                DB::purge();
                $result = app(RecordVerifiedPayment::class)->handle(new VerifiedPaymentEvent(
                    providerCode: 'midtrans',
                    eventId: 'concurrent-evt-001',
                    eventType: 'payment.settlement',
                    invoiceNumber: $invoiceNumber,
                    providerPaymentId: 'concurrent-pay-001',
                    outcome: PaymentOutcome::Succeeded,
                    amountIdr: $amountIdr,
                    currency: 'IDR',
                    safeMetadata: [],
                ));
                fwrite($pair[1], $result->status."\n");
                fclose($pair[1]);
                exit(0);
            } catch (Throwable $exception) {
                fwrite($pair[1], 'error:'.get_class($exception).':'.$exception->getMessage()."\n");
                fclose($pair[1]);
                exit(1);
            }
        }

        fclose($pair[1]);
        $barrier[] = $pair[0];
        $children[] = $pid;
    }

    foreach ($barrier as $socket) {
        fwrite($socket, 'x');
    }
    $results = array_map(static fn ($socket): string => trim((string) stream_get_contents($socket)), $barrier);
    foreach ($barrier as $socket) {
        fclose($socket);
    }
    foreach ($children as $pid) {
        pcntl_waitpid($pid, $status);
        expect(pcntl_wifexited($status) && pcntl_wexitstatus($status) === 0)->toBeTrue(implode(' | ', $results));
    }

    expect($results)->toContain('processed')
        ->and(Tenant::query()->findOrFail($tenantId)->status)->toBe('active')
        ->and(SubscriptionPayment::query()->where('tenant_id', $tenantId)->count())->toBe(1);
});
