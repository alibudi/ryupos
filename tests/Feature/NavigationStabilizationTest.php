<?php

use App\Models\Core\Organization\Models\Branch;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DemoEnvironmentSeeder;
use Inertia\Testing\AssertableInertia;

test('owner keeps full sidebar on inventory, controls page renders without 500, and tenant-level pages retain outlet link', function () {
    $this->seed(DemoEnvironmentSeeder::class);

    $owner = User::query()->where('email', 'owner@demo-store.test')->firstOrFail();
    $tenant = Tenant::query()->where('slug', 'demo-store')->firstOrFail();
    $branch = Branch::query()->where('tenant_id', $tenant->getKey())->where('code', 'DEMO-001')->firstOrFail();

    // UI-01: Inventory must NOT overwrite shared navigation prop
    $this->actingAs($owner)
        ->get(route('tenant.branches.inventory.index', ['tenant' => $tenant->slug, 'branch' => $branch->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('inventory/Index')
            ->has('inventoryNavigation')
            ->where('navigation.groups.0.title', 'Outlet')
            ->has('navigation.groups.0.items', 12));

    // UI-02: Kontrol Stok must return 200 (fixed Collection::with crash) with full sidebar
    $this->actingAs($owner)
        ->get(route('tenant.branches.inventory.controls.index', ['tenant' => $tenant->slug, 'branch' => $branch->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('inventory/Controls/Index')
            ->where('navigation.groups.0.title', 'Outlet')
            ->has('navigation.groups.0.items', 12));

    // UI-03: Multi-outlet and Billing retain Outlet quick-link group alongside Workspace group
    foreach ([
        route('tenant.inventory.dashboard', ['tenant' => $tenant->slug]),
        route('tenant.billing.show', ['tenant' => $tenant->slug]),
    ] as $url) {
        $this->actingAs($owner)
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('navigation.groups.0.title', 'Outlet')
                ->where('navigation.groups.0.items.0.title', $branch->name)
                ->where('navigation.groups.1.title', 'Workspace'));
    }
});
