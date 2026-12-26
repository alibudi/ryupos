<?php

namespace App\Http\Middleware;

use App\Core\Tenancy\TenantContext;
use App\Models\Modules\Subscription\Models\Subscription;
use App\Modules\Subscription\Services\EffectiveSubscriptionAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $navigation = [
            'contextLabel' => 'Akun',
            'contextName' => $request->user()?->name ?? '',
            'groups' => [],
        ];

        if ($request->user() !== null && Gate::allows('platform.admin')) {
            $navigation = [
                'contextLabel' => 'Platform Admin',
                'contextName' => $request->user()->name,
                'groups' => [[
                    'title' => 'Platform',
                    'items' => [
                        ['title' => 'Dashboard', 'href' => route('platform.dashboard'), 'iconKey' => 'dashboard'],
                        ['title' => 'Tenant', 'href' => route('platform.tenants.index'), 'iconKey' => 'tenants'],
                        ['title' => 'Katalog modul', 'href' => route('platform.catalog.index'), 'iconKey' => 'catalog'],
                        ['title' => 'Paket & harga', 'href' => route('platform.plans.index'), 'iconKey' => 'plans'],
                        ['title' => 'Landing page', 'href' => route('platform.landing.edit'), 'iconKey' => 'landing'],
                        ['title' => 'Audit', 'href' => route('platform.audit.index'), 'iconKey' => 'audit'],
                    ],
                ]],
            ];
        } else {
            $context = app(TenantContext::class);
            if ($request->user() !== null
                && $context->tenantId() !== null
                && $context->belongsToUser($request->user())) {
                $tenant = $context->tenant();
                $branch = $context->branch();
                $subscription = Subscription::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->latest('id')
                    ->first();
                $subscriptionAccess = app(EffectiveSubscriptionAccess::class);
                $canUseInventory = $subscription !== null
                    && $subscriptionAccess->hasFeature($subscription, 'inventory.basic');
                $canUsePos = $subscription !== null
                    && $subscriptionAccess->hasFeature($subscription, 'point_of_sales.checkout');
                $roles = $context->tenantRoleAssignments()->pluck('role.name')
                    ->merge($context->branchRoleAssignments()->pluck('role.name'))
                    ->unique()->values();
                $items = [[
                    'title' => 'Dashboard',
                    'href' => $branch === null
                        ? route('tenant.dashboard', ['tenant' => $tenant->slug])
                        : route('tenant.branches.dashboard', ['tenant' => $tenant->slug, 'branch' => $branch->slug]),
                    'iconKey' => 'dashboard',
                ]];
                if ($context->allowsPermission('inventory.read') && $canUseInventory) {
                    $items[] = [
                        'title' => 'Inventory',
                        'href' => $branch === null
                            ? route('tenant.dashboard', ['tenant' => $tenant->slug])
                            : route('tenant.branches.inventory.index', ['tenant' => $tenant->slug, 'branch' => $branch->slug]),
                        'iconKey' => 'inventory',
                    ];
                }
                if ($context->tenantRoleAssignments()->contains(
                    fn ($assignment): bool => in_array($assignment->role?->slug, ['owner', 'tenant_owner', 'tenant_admin'], true),
                )) {
                    $items[] = [
                        'title' => 'Langganan & billing',
                        'href' => route('tenant.billing.show', ['tenant' => $tenant->slug]),
                        'iconKey' => 'billing',
                    ];
                }
                if ($branch !== null && $context->allowsPermission('pos.read') && $canUsePos) {
                    $items[] = [
                        'title' => 'Kasir',
                        'href' => route('tenant.branches.pos.index', ['tenant' => $tenant->slug, 'branch' => $branch->slug]),
                        'iconKey' => 'pos',
                    ];
                    $items[] = [
                        'title' => 'Riwayat transaksi',
                        'href' => route('tenant.branches.pos.sales.index', ['tenant' => $tenant->slug, 'branch' => $branch->slug]),
                        'iconKey' => 'sales',
                    ];
                    if ($context->allowsPermission('pos.shifts.open') || $context->allowsPermission('pos.shifts.close')) {
                        $items[] = [
                            'title' => 'Shift kasir',
                            'href' => route('tenant.branches.pos.shifts.index', ['tenant' => $tenant->slug, 'branch' => $branch->slug]),
                            'iconKey' => 'shifts',
                        ];
                    }
                    if ($context->allowsPermission('pos.reports.read')) {
                        $items[] = [
                            'title' => 'Laporan POS',
                            'href' => route('tenant.branches.pos.reports.index', ['tenant' => $tenant->slug, 'branch' => $branch->slug]),
                            'iconKey' => 'reports',
                        ];
                    }
                }

                $navigation = [
                    'contextLabel' => $roles->isEmpty() ? 'Workspace' : $roles->implode(' · '),
                    'contextName' => $tenant->name.($branch === null ? '' : ' · '.$branch->name),
                    'groups' => [['title' => $branch === null ? 'Workspace' : 'Outlet', 'items' => $items]],
                ];
            }
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'navigation' => $navigation,
        ];
    }
}
