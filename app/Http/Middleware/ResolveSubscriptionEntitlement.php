<?php

namespace App\Http\Middleware;

use App\Core\Tenancy\TenantContext;
use App\Models\Modules\Subscription\Models\Subscription;
use App\Models\User;
use App\Modules\Subscription\Services\EffectiveSubscriptionAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class ResolveSubscriptionEntitlement
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $featureCode, string $operation = 'operate'): Response
    {
        $context = app(TenantContext::class);

        abort_unless($request->user() instanceof User
            && $context->tenantId() !== null
            && $context->belongsToUser($request->user()), 404);

        $subscription = Subscription::query()
            ->where('tenant_id', $context->tenantId())
            ->latest('id')
            ->first();

        if ($subscription === null) {
            abort(402, 'An active subscription is required.');
        }

        $access = app(EffectiveSubscriptionAccess::class);
        $status = $access->effectiveStatus($subscription);

        if (in_array($operation, ['read', 'export'], true)) {
            return $next($request);
        }

        if ($operation === 'close_open_work' && in_array($status->value, ['past_due', 'expired'], true)) {
            Gate::authorize('tenant.permission', $featureCode.'.close_open_work');

            return $next($request);
        }

        if (! $access->hasFeature($subscription, $featureCode)) {
            abort(403, 'This subscription does not include the required feature.');
        }

        return $next($request);
    }
}
