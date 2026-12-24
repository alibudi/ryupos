<?php

namespace App\Http\Middleware;

use App\Core\Tenancy\TenantContext;
use App\Models\Core\Organization\Models\Branch;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class ResolveBranchContext
{
    public function __construct(private TenantContext $context) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $parameter = 'branch'): Response
    {
        $context = $this->context;
        $context->clearBranch();

        $branchSlug = $request->route($parameter);

        if (! is_string($branchSlug) || $context->tenantId() === null) {
            abort(404);
        }

        $branch = Branch::query()
            ->where('tenant_id', $context->tenantId())
            ->where('slug', $branchSlug)
            ->where('status', 'active')
            ->first();

        if ($branch === null) {
            abort(404);
        }

        try {
            $context->resolveBranch($branch);
        } catch (AuthorizationException) {
            abort(404);
        }

        $request->attributes->set(TenantContext::class, $context);

        Gate::authorize('view', $branch);

        return $next($request);
    }
}
