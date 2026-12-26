<?php

namespace App\Http\Middleware;

use App\Core\Tenancy\TenantContext;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Core\Tenancy\Models\TenantMembership;
use App\Models\User;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenantContext
{
    /** @var array<int, string> */
    public const array PENDING_OWNER_ALLOWED_ROUTES = [
        'tenant.billing.show',
        'tenant.billing.checkout',
        'tenant.billing.trial',
        'tenant.billing.invoices.show',
    ];

    public function __construct(private TenantContext $context) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $parameter = 'tenant'): Response
    {
        $context = $this->context;
        $context->clear();

        $tenantSlug = $request->route($parameter);
        $user = $request->user();

        if (! is_string($tenantSlug) || ! $user instanceof User) {
            abort(404);
        }

        $allowsPendingOwner = in_array($request->route()?->getName(), self::PENDING_OWNER_ALLOWED_ROUTES, true);

        $tenant = Tenant::query()
            ->where('slug', $tenantSlug)
            ->when(
                $allowsPendingOwner,
                fn ($query) => $query->whereIn('status', ['active', 'pending']),
                fn ($query) => $query->where('status', 'active'),
            )
            ->first();

        if ($tenant === null) {
            abort(404);
        }

        $membership = TenantMembership::query()
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $user->getAuthIdentifier())
            ->where('status', 'active')
            ->first();

        if ($membership === null) {
            abort(404);
        }

        if ($tenant->status === 'pending') {
            if (! $allowsPendingOwner) {
                abort(404);
            }

            try {
                $context->resolvePendingTenant($tenant, $membership, $user);
            } catch (AuthorizationException) {
                abort(404);
            }

            $request->attributes->set(TenantContext::class, $context);
            Gate::authorize('viewPendingOnboarding', $tenant);

            return $next($request);
        }

        $context->resolveTenant($tenant, $membership, $user);
        $request->attributes->set(TenantContext::class, $context);

        Gate::authorize('view', $tenant);

        return $next($request);
    }
}
