<?php

namespace App\Http\Controllers\Modules\Subscription;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Subscription\StartSubscriptionRequest;
use App\Models\Modules\Platform\Models\PlanVersion;
use App\Models\Modules\Platform\Models\PlatformAuditEvent;
use App\Models\Modules\Subscription\Models\Subscription;
use App\Modules\Subscription\Actions\CreateSubscriptionInvoice;
use App\Modules\Subscription\Actions\StartSubscriptionTrial;
use App\Modules\Subscription\Enums\BillingInterval;
use App\Modules\Subscription\Enums\SubscriptionStatus;
use App\Modules\Subscription\Exceptions\PlanTermsChanged;
use App\Modules\Subscription\Services\EffectiveSubscriptionAccess;
use App\Modules\Subscription\Services\PaymentProviderRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class SubscriptionController extends Controller
{
    public function show(Request $request, TenantContext $context, EffectiveSubscriptionAccess $access): Response
    {
        $this->authorizeBillingManager($context);
        $subscription = Subscription::query()
            ->where('tenant_id', $context->tenantId())
            ->with(['invoices' => fn ($query) => $query->latest('id')])
            ->latest('id')
            ->first();

        return Inertia::render('subscription/Show', [
            'tenant' => [
                'slug' => $context->tenant()->slug,
                'name' => $context->tenant()->name,
                'status' => $context->tenant()->status,
            ],
            'availablePlans' => PlanVersion::query()
                ->with('plan:id,name,slug')
                ->whereNotNull('sellable_at')
                ->whereHas('plan', fn ($query) => $query->where('status', 'active'))
                ->orderBy('sort_order')
                ->get()
                ->map(fn (PlanVersion $version): array => [
                    'id' => $version->getKey(),
                    'name' => $version->display_name,
                    'slug' => $version->plan->slug,
                    'monthlyPriceIdr' => $version->monthly_price_idr,
                    'yearlyPriceIdr' => $version->yearly_price_idr,
                    'trialDays' => $version->trial_days,
                ])->values(),
            'currentPlanVersion' => $request->session()->get('currentPlanVersion'),
            'subscription' => $subscription === null ? null : [
                'status' => $access->effectiveStatus($subscription)->value,
                'plan' => $access->effectiveSnapshot($subscription),
                'currentPeriodEndsAt' => $access->effectivePeriodEndsAt($subscription)?->toIso8601String(),
                'trialEndsAt' => $subscription->trial_ends_at?->toIso8601String(),
                'invoices' => $subscription->invoices->map(fn ($invoice): array => [
                    'id' => $invoice->getKey(),
                    'number' => $invoice->invoice_number,
                    'status' => $invoice->status->value,
                    'amountIdr' => $invoice->amount_idr,
                    'interval' => $invoice->billing_interval->value,
                    'createdAt' => $invoice->created_at?->toIso8601String(),
                ])->values(),
            ],
        ]);
    }

    public function checkout(
        StartSubscriptionRequest $request,
        TenantContext $context,
        CreateSubscriptionInvoice $createInvoice,
        PaymentProviderRegistry $providers,
    ): RedirectResponse {
        $this->authorizeBillingManager($context);
        $data = $request->validated();
        $planVersion = PlanVersion::query()
            ->whereKey($data['plan_version_id'])
            ->firstOrFail();

        try {
            $invoice = $createInvoice->handle(
                $context->tenant(),
                $request->user(),
                $planVersion,
                BillingInterval::from($data['billing_interval']),
                $data['idempotency_key'] ?? (string) Str::uuid(),
            );
        } catch (PlanTermsChanged $exception) {
            return back()->withErrors([
                'plan_terms_changed' => 'Harga atau paket berubah. Tinjau harga terbaru dan kirim ulang untuk mengonfirmasi.',
            ])->with('currentPlanVersion', [
                'id' => $exception->currentPlanVersion->getKey(),
                'name' => $exception->currentPlanVersion->display_name,
                'monthlyPriceIdr' => $exception->currentPlanVersion->monthly_price_idr,
                'yearlyPriceIdr' => $exception->currentPlanVersion->yearly_price_idr,
            ]);
        }

        $provider = $providers->configuredProvider();

        if ($provider !== null) {
            try {
                $checkout = $provider->createCheckout($invoice);
            } catch (Throwable $exception) {
                report($exception);

                return to_route('tenant.billing.show', ['tenant' => $context->tenant()->slug])
                    ->withErrors(['payment' => 'Pembayaran belum dapat disiapkan. Periksa konfigurasi gateway atau coba lagi.']);
            }

            if (! str_starts_with($checkout->checkoutUrl, 'https://')) {
                abort(502, 'Payment provider returned an invalid checkout URL.');
            }

            return redirect()->away($checkout->checkoutUrl);
        }

        return to_route('tenant.billing.show', ['tenant' => $context->tenant()->slug])
            ->with('success', "Invoice {$invoice->invoice_number} dibuat. Payment gateway belum dikonfigurasi; invoice belum dibayar.");
    }

    public function startTrial(StartSubscriptionRequest $request, TenantContext $context, StartSubscriptionTrial $startTrial): RedirectResponse
    {
        $this->authorizeBillingManager($context);
        $data = $request->validated();
        $planVersion = PlanVersion::query()
            ->whereKey($data['plan_version_id'])
            ->firstOrFail();

        try {
            $startTrial->handle(
                $context->tenant(),
                $request->user(),
                $planVersion,
                BillingInterval::from($data['billing_interval']),
            );
        } catch (PlanTermsChanged $exception) {
            return back()->withErrors(['plan_terms_changed' => 'Paket berubah. Tinjau syarat terbaru sebelum memulai trial.'])
                ->with('currentPlanVersion', ['id' => $exception->currentPlanVersion->getKey()]);
        }

        return to_route('tenant.billing.show', ['tenant' => $context->tenant()->slug])->with('success', 'Trial telah dimulai.');
    }

    public function cancel(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeBillingManager($context);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        DB::transaction(function () use ($request, $context, $data): void {
            $subscription = Subscription::query()
                ->where('tenant_id', $context->tenantId())
                ->whereIn('status', [SubscriptionStatus::Trialing, SubscriptionStatus::Active])
                ->lockForUpdate()
                ->firstOrFail();
            $wasScheduled = $subscription->cancel_at_period_end;
            $subscription->forceFill(['cancel_at_period_end' => true])->save();

            if ($wasScheduled) {
                return;
            }

            PlatformAuditEvent::query()->create([
                'actor_user_id' => $request->user()->getKey(),
                'event_type' => 'subscription.cancellation_scheduled',
                'subject_type' => Subscription::class,
                'subject_id' => $subscription->getKey(),
                'before_values' => ['cancel_at_period_end' => $wasScheduled],
                'after_values' => ['cancel_at_period_end' => true],
                'reason' => $data['reason'],
            ]);
        });

        return to_route('tenant.billing.show', ['tenant' => $context->tenant()->slug])->with('success', 'Pembatalan dijadwalkan pada akhir periode berjalan.');
    }

    private function authorizeBillingManager(TenantContext $context): void
    {
        Gate::authorize('tenant.permission', 'subscription.billing.manage');
    }
}
