<?php

use App\Core\Tenancy\TenantContext;
use App\Models\Core\Organization\Models\Branch;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Core\Tenancy\Models\TenantMembership;
use App\Models\Modules\Inventory\Models\Product;
use App\Models\Modules\Inventory\Models\ProductCategory;
use App\Models\Modules\Platform\Models\PlatformAdministrator;
use App\Models\Modules\PointOfSales\Models\PosSale;
use App\Models\Modules\PointOfSales\Models\PosShift;
use App\Models\User;
use Database\Seeders\DemoEnvironmentSeeder;
use Inertia\Testing\AssertableInertia;

test('demo environment seeder creates isolated demo store, accounts, operational data, and is idempotent', function () {
    $this->seed(DemoEnvironmentSeeder::class);
    $this->seed(DemoEnvironmentSeeder::class);

    $tenant = Tenant::query()->where('slug', 'demo-store')->firstOrFail();
    $branch = Branch::query()->where('tenant_id', $tenant->getKey())->where('code', 'DEMO-001')->firstOrFail();
    $owner = User::query()->where('email', 'owner@demo-store.test')->firstOrFail();
    $ownerMembership = TenantMembership::query()->where('tenant_id', $tenant->getKey())->where('user_id', $owner->getKey())->firstOrFail();

    $context = app(TenantContext::class);
    $context->resolveTenant($tenant, $ownerMembership, $owner);
    $context->resolveBranch($branch);

    try {
        expect($tenant->status)->toBe('active')
            ->and($branch->status)->toBe('active')
            ->and(ProductCategory::query()->where('tenant_id', $tenant->getKey())->count())->toBe(5)
            ->and(Product::query()->where('tenant_id', $tenant->getKey())->count())->toBe(20)
            ->and(PosSale::query()->where('tenant_id', $tenant->getKey())->count())->toBe(3)
            ->and(PosShift::query()->where('tenant_id', $tenant->getKey())->where('status', 'open')->count())->toBe(0);
    } finally {
        $context->clear();
    }

    $platformAdmin = User::query()->where('email', 'platform.admin@ryupos.test')->firstOrFail();
    $cashier = User::query()->where('email', 'cashier@demo-store.test')->firstOrFail();
    $inventory = User::query()->where('email', 'inventory@demo-store.test')->firstOrFail();

    expect(PlatformAdministrator::query()->where('user_id', $platformAdmin->getKey())->exists())->toBeTrue()
        ->and(TenantMembership::query()->where('tenant_id', $tenant->getKey())->where('user_id', $platformAdmin->getKey())->exists())->toBeFalse()
        ->and(PlatformAdministrator::query()->where('user_id', $owner->getKey())->exists())->toBeFalse();

    // Platform admin can access /platform but not tenant dashboard
    $this->actingAs($platformAdmin)->get(route('platform.dashboard'))->assertOk();
    $this->actingAs($platformAdmin)->get(route('tenant.branches.dashboard', ['tenant' => $tenant->slug, 'branch' => $branch->slug]))->assertNotFound();

    // Cashier sees POS links and can open terminal, but cannot access billing or inventory
    $this->actingAs($cashier)
        ->get(route('tenant.branches.dashboard', ['tenant' => $tenant->slug, 'branch' => $branch->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('navigation.groups.0.items', function ($items): bool {
                $keys = collect($items)->pluck('iconKey')->all();

                return in_array('pos', $keys, true)
                    && in_array('sales', $keys, true)
                    && in_array('shifts', $keys, true)
                    && ! in_array('billing', $keys, true)
                    && ! in_array('inventory', $keys, true);
            }));

    $this->actingAs($cashier)->get(route('tenant.branches.pos.index', ['tenant' => $tenant->slug, 'branch' => $branch->slug]))->assertOk();
    $this->actingAs($cashier)->get(route('tenant.billing.show', ['tenant' => $tenant->slug]))->assertForbidden();
    $this->actingAs($cashier)->get(route('tenant.branches.inventory.index', ['tenant' => $tenant->slug, 'branch' => $branch->slug]))->assertForbidden();

    // Inventory staff can access inventory but not POS
    $this->actingAs($inventory)->get(route('tenant.branches.inventory.index', ['tenant' => $tenant->slug, 'branch' => $branch->slug]))->assertOk();
    $this->actingAs($inventory)->get(route('tenant.branches.pos.index', ['tenant' => $tenant->slug, 'branch' => $branch->slug]))->assertForbidden();
});

test('demo environment seeder refuses to run in production', function () {
    $originalEnv = app()->environment();
    app()->detectEnvironment(fn (): string => 'production');

    try {
        expect(fn () => (new DemoEnvironmentSeeder)->run())->toThrow(RuntimeException::class);
    } finally {
        app()->detectEnvironment(fn (): string => $originalEnv);
    }
});
