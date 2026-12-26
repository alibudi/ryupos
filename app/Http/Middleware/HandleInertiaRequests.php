<?php

namespace App\Http\Middleware;

use App\Core\Tenancy\TenantContext;
use App\Models\Core\Authorization\Models\BranchRoleAssignment;
use App\Models\Modules\Subscription\Models\Subscription;
use App\Models\User;
use App\Modules\Subscription\Services\EffectiveSubscriptionAccess;
use Illuminate\Database\Eloquent\Builder;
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
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'navigation' => fn (): array => $this->resolveNavigation($request),
        ];
    }

    /** @return array{contextLabel: string, contextName: string, groups: array<int, array{title: string, items: array<int, array{title: string, href: string, iconKey: string}>}>} */
    private function resolveNavigation(Request $request): array
    {
        $navigation = [
            'contextLabel' => 'Akun',
            'contextName' => $request->user()?->name ?? '',
            'groups' => [],
        ];
        $platformGroup = null;
        if ($request->user() !== null && Gate::allows('platform.admin')) {
            $platformGroup = [
                'title' => 'Platform Admin',
                'items' => [
                    ['title' => 'Dashboard platform', 'href' => route('platform.dashboard'), 'iconKey' => 'dashboard'],
                    ['title' => 'Tenant', 'href' => route('platform.tenants.index'), 'iconKey' => 'tenants'],
                    ['title' => 'Katalog modul', 'href' => route('platform.catalog.index'), 'iconKey' => 'catalog'],
                    ['title' => 'Paket & harga', 'href' => route('platform.plans.index'), 'iconKey' => 'plans'],
                    ['title' => 'Landing page', 'href' => route('platform.landing.edit'), 'iconKey' => 'landing'],
                    ['title' => 'Audit', 'href' => route('platform.audit.index'), 'iconKey' => 'audit'],
                ],
            ];
        }

        $context = app(TenantContext::class);
        if ($request->user() !== null && $context->tenantId() !== null && $context->belongsToUser($request->user())) {
            $tenant = $context->tenant();
            $branch = $context->branch();
            $isPendingOnboarding = $context->isPendingOnboarding();
            $items = [];

            if ($isPendingOnboarding) {
                if ($context->allowsPermission('subscription.billing.manage')) {
                    $items[] = [
                        'title' => 'Langganan & billing',
                        'href' => route('tenant.billing.show', ['tenant' => $tenant->slug]),
                        'iconKey' => 'billing',
                    ];
                }

                $groups = $items === [] ? [] : [['title' => 'Aktivasi workspace', 'items' => $items]];
                if ($platformGroup !== null) {
                    $groups[] = $platformGroup;
                }

                $navigation = [
                    'contextLabel' => 'Owner · Menunggu aktivasi',
                    'contextName' => $tenant->name,
                    'groups' => $groups,
                ];
            } else {
                $subscription = Subscription::query()->where('tenant_id', $tenant->getKey())->latest('id')->first();
                $subscriptionAccess = app(EffectiveSubscriptionAccess::class);
                $canUseInventory = $subscription !== null && $subscriptionAccess->hasFeature($subscription, 'inventory.basic');
                $canUseTransfers = $subscription !== null && $subscriptionAccess->hasFeature($subscription, 'inventory.transfers');
                $canUsePos = $subscription !== null && $subscriptionAccess->hasFeature($subscription, 'point_of_sales.checkout');
                $roles = $context->tenantRoleAssignments()->pluck('role.name')
                    ->merge($context->branchRoleAssignments()->pluck('role.name'))->unique()->values();

                if ($branch !== null && $context->allowsPermission('dashboard.read')) {
                    $items[] = [
                        'title' => 'Ringkasan outlet',
                        'href' => route('tenant.branches.dashboard', ['tenant' => $tenant->slug, 'branch' => $branch->slug]),
                        'iconKey' => 'dashboard',
                    ];
                }
                if ($branch !== null && $context->allowsPermission('inventory.read') && $canUseInventory) {
                    $items[] = [
                        'title' => 'Inventory',
                        'href' => route('tenant.branches.inventory.index', ['tenant' => $tenant->slug, 'branch' => $branch->slug]),
                        'iconKey' => 'inventory',
                    ];
                    if (collect(['inventory.adjustments.submit', 'inventory.adjustments.approve', 'inventory.opnames.submit', 'inventory.opnames.approve'])
                        ->contains(fn (string $permission): bool => $context->allowsPermission($permission))) {
                        $items[] = [
                            'title' => 'Kontrol stok',
                            'href' => route('tenant.branches.inventory.controls.index', ['tenant' => $tenant->slug, 'branch' => $branch->slug]),
                            'iconKey' => 'controls',
                        ];
                    }
                    $items[] = [
                        'title' => 'Laporan inventory',
                        'href' => route('tenant.branches.inventory.reports.index', ['tenant' => $tenant->slug, 'branch' => $branch->slug]),
                        'iconKey' => 'reports',
                    ];
                    if ($context->allowsPermission('inventory.transfers.manage') && $canUseTransfers) {
                        $items[] = [
                            'title' => 'Transfer stok',
                            'href' => route('tenant.branches.inventory.transfers.index', ['tenant' => $tenant->slug, 'branch' => $branch->slug]),
                            'iconKey' => 'transfers',
                        ];
                    }
                }
                if ($context->allowsPermission('inventory.dashboard.multi_outlet')
                    && $subscription !== null && $subscriptionAccess->hasFeature($subscription, 'inventory.multi_outlet_dashboard')) {
                    $items[] = [
                        'title' => 'Ringkasan multi-outlet',
                        'href' => route('tenant.inventory.dashboard', ['tenant' => $tenant->slug]),
                        'iconKey' => 'inventory-dashboard',
                    ];
                }
                if ($context->allowsPermission('subscription.billing.manage')) {
                    $items[] = [
                        'title' => 'Langganan & billing',
                        'href' => route('tenant.billing.show', ['tenant' => $tenant->slug]),
                        'iconKey' => 'billing',
                    ];
                }
                if ($context->allowsPermission('tenant.invitations.manage')) {
                    $items[] = [
                        'title' => 'Undangan tim',
                        'href' => route('tenant.invitations.index', ['tenant' => $tenant->slug]),
                        'iconKey' => 'invitations',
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

                $groups = $items === [] ? [] : [['title' => $branch === null ? 'Workspace' : 'Outlet', 'items' => $items]];
                if ($branch === null && $request->user() instanceof User) {
                    $branchGroup = $this->tenantOutletGroup($request->user(), (int) $tenant->getKey());
                    if ($branchGroup !== null) {
                        array_unshift($groups, $branchGroup);
                    }
                }
                if ($platformGroup !== null) {
                    $groups[] = $platformGroup;
                }
                $navigation = [
                    'contextLabel' => $roles->isEmpty() ? 'Workspace' : $roles->implode(' · '),
                    'contextName' => $tenant->name.($branch === null ? '' : ' · '.$branch->name),
                    'groups' => $groups,
                ];
            }
        } else {
            $groups = [];
            if ($platformGroup !== null) {
                $groups[] = $platformGroup;
            }
            if ($request->user() instanceof User) {
                $workspaceGroup = $this->workspaceGroup($request->user());
                if ($workspaceGroup !== null) {
                    $groups[] = $workspaceGroup;
                }
            }

            $navigation = [
                'contextLabel' => $platformGroup !== null ? 'Platform Admin' : ($groups === [] ? 'Akun' : 'Workspace'),
                'contextName' => $request->user()?->name ?? '',
                'groups' => $groups,
            ];
        }

        return $navigation;
    }

    /** @return array{title: string, items: array<int, array{title: string, href: string, iconKey: string}>}|null */
    private function tenantOutletGroup(User $user, int $tenantId): ?array
    {
        $assignments = BranchRoleAssignment::query()
            ->with(['tenant:id,name,slug', 'branch:id,tenant_id,name,slug'])
            ->where('tenant_id', $tenantId)
            ->where('role_scope', 'branch')
            ->whereHas('membership', fn (Builder $query) => $query->where('user_id', $user->getKey())
                ->where('status', 'active')
                ->whereHas('tenant', fn (Builder $tenantQuery) => $tenantQuery->where('status', 'active')))
            ->whereHas('branch', fn (Builder $query) => $query->where('status', 'active'))
            ->whereHas('role', fn (Builder $query) => $query->where('scope', 'branch')->where('status', 'active')
                ->whereHas('permissions', fn (Builder $permissionQuery) => $permissionQuery
                    ->where('permissions.code', 'dashboard.read')->where('permissions.scope', 'branch')))
            ->orderBy('branch_id')->limit(20)->get();

        if ($assignments->isEmpty()) {
            return null;
        }

        return [
            'title' => 'Outlet',
            'items' => $assignments->map(fn (BranchRoleAssignment $assignment): array => [
                'title' => $assignment->branch->name,
                'href' => route('tenant.branches.dashboard', [
                    'tenant' => $assignment->tenant->slug,
                    'branch' => $assignment->branch->slug,
                ]),
                'iconKey' => 'dashboard',
            ])->values()->all(),
        ];
    }

    /** @return array{title: string, items: array<int, array{title: string, href: string, iconKey: string}>}|null */
    private function workspaceGroup(User $user): ?array
    {
        $assignments = BranchRoleAssignment::query()
            ->with(['tenant:id,name,slug', 'branch:id,tenant_id,name,slug', 'role:id,name'])
            ->where('role_scope', 'branch')
            ->whereHas('membership', fn (Builder $query) => $query->where('user_id', $user->getKey())
                ->where('status', 'active')
                ->whereHas('tenant', fn (Builder $tenantQuery) => $tenantQuery->where('status', 'active')))
            ->whereHas('branch', fn (Builder $query) => $query->where('status', 'active'))
            ->whereHas('role', fn (Builder $query) => $query->where('scope', 'branch')->where('status', 'active')
                ->whereHas('permissions', fn (Builder $permissionQuery) => $permissionQuery
                    ->where('permissions.code', 'dashboard.read')->where('permissions.scope', 'branch')))
            ->orderBy('tenant_id')->orderBy('branch_id')->limit(50)->get();

        if ($assignments->isEmpty()) {
            return null;
        }

        return [
            'title' => 'Workspace',
            'items' => $assignments->map(fn (BranchRoleAssignment $assignment): array => [
                'title' => $assignment->tenant->name.' · '.$assignment->branch->name,
                'href' => route('tenant.branches.dashboard', [
                    'tenant' => $assignment->tenant->slug,
                    'branch' => $assignment->branch->slug,
                ]),
                'iconKey' => 'dashboard',
            ])->values()->all(),
        ];
    }
}
