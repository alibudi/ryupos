<?php

namespace App\Providers;

use App\Core\Tenancy\TenantContext;
use App\Models\Core\Organization\Models\Branch;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Core\Tenancy\Models\TenantInvitation;
use App\Models\Modules\Platform\Models\PlatformAdministrator;
use App\Models\Modules\Subscription\Models\Subscription;
use App\Models\User;
use App\Modules\Subscription\Services\EffectiveSubscriptionAccess;
use App\Policies\Core\Organization\BranchPolicy;
use App\Policies\Core\Tenancy\TenantInvitationPolicy;
use App\Policies\Core\Tenancy\TenantPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class, fn (): TenantContext => new TenantContext);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Gate::policy(Tenant::class, TenantPolicy::class);
        Gate::policy(TenantInvitation::class, TenantInvitationPolicy::class);
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::define('platform.admin', fn (User $user): bool => PlatformAdministrator::query()
            ->where('user_id', $user->getKey())
            ->exists());
        Gate::define('tenant.permission', function (User $user, string $permissionCode): bool {
            $context = app(TenantContext::class);

            return $context->tenantId() !== null
                && $context->belongsToUser($user)
                && $context->allowsPermission($permissionCode);
        });
        Gate::define('subscription.feature', function (User $user, string $featureCode): bool {
            $context = app(TenantContext::class);

            if ($context->tenantId() === null || ! $context->belongsToUser($user)) {
                return false;
            }

            $subscription = Subscription::query()
                ->where('tenant_id', $context->tenantId())
                ->latest('id')
                ->first();

            return $subscription !== null
                && app(EffectiveSubscriptionAccess::class)->hasFeature($subscription, $featureCode);
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
