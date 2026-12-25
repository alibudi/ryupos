<?php

namespace App\Http\Controllers\Modules\Platform;

use App\Http\Controllers\Controller;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\Subscription\Models\Subscription;
use App\Models\Modules\Subscription\Models\SubscriptionInvoice;
use App\Models\Modules\Subscription\Models\SubscriptionWebhookEvent;
use App\Modules\Subscription\Services\EffectiveSubscriptionAccess;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(EffectiveSubscriptionAccess $access): Response
    {
        $effectiveCounts = [];
        $mrr = 0;

        foreach (Subscription::query()->cursor() as $subscription) {
            $status = $access->effectiveStatus($subscription)->value;
            $effectiveCounts[$status] = ($effectiveCounts[$status] ?? 0) + 1;

            if ($status === 'active') {
                $snapshot = $access->effectiveSnapshot($subscription);
                $mrr += ($snapshot['interval'] ?? 'monthly') === 'yearly'
                    ? (int) floor((int) ($snapshot['amount_idr'] ?? 0) / 12)
                    : (int) ($snapshot['amount_idr'] ?? 0);
            }
        }

        return Inertia::render('platform/Dashboard', [
            'tenantCounts' => [
                'all' => Tenant::query()->count(),
                'pending' => Tenant::query()->where('status', 'pending')->count(),
                'active' => Tenant::query()->where('status', 'active')->count(),
                'suspended' => Tenant::query()->where('status', 'suspended')->count(),
            ],
            'billingMetrics' => [
                'trialing' => $effectiveCounts['trialing'] ?? 0,
                'active' => $effectiveCounts['active'] ?? 0,
                'pastDue' => $effectiveCounts['past_due'] ?? 0,
                'expired' => $effectiveCounts['expired'] ?? 0,
                'mrrIdr' => $mrr,
                'dueSoon' => Subscription::query()->whereNotNull('current_period_ends_at')
                    ->whereBetween('current_period_ends_at', [now(), now()->addDays(7)])->count(),
                'pendingInvoices' => SubscriptionInvoice::query()->where('status', 'pending')->count(),
                'paidInvoices' => SubscriptionInvoice::query()->where('status', 'paid')->count(),
                'failedWebhooks' => SubscriptionWebhookEvent::query()->whereIn('status', ['rejected', 'failed'])->count(),
            ],
        ]);
    }
}
