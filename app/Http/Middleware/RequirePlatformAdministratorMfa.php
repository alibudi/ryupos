<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Laravel\Fortify\Features;
use Symfony\Component\HttpFoundation\Response;

class RequirePlatformAdministratorMfa
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() instanceof User || config('app.env') !== 'production') {
            return $next($request);
        }

        if (! Features::canManageTwoFactorAuthentication()) {
            abort(403, 'Two-factor authentication is required for platform administration but is not enabled.');
        }

        if (! $request->user()->hasEnabledTwoFactorAuthentication()) {
            return to_route('security.edit')->with('platform_mfa_required', true);
        }

        return $next($request);
    }
}
