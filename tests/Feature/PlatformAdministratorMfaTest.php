<?php

use App\Models\Modules\Platform\Models\PlatformAdministrator;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('production platform access redirects administrators without confirmed two factor to setup', function () {
    config(['app.env' => 'production']);
    $administrator = User::factory()->create();
    PlatformAdministrator::query()->create(['user_id' => $administrator->getKey()]);

    $this->actingAs($administrator)
        ->get(route('platform.dashboard'))
        ->assertRedirect(route('security.edit'))
        ->assertSessionHas('platform_mfa_required', true);

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Security')
            ->where('platformMfaRequired', true)
            ->where('canManageTwoFactor', true)
            ->where('twoFactorEnabled', false));
});

test('production platform access succeeds with confirmed two factor enabled', function () {
    config(['app.env' => 'production']);
    $administrator = User::factory()->withTwoFactor()->create();
    PlatformAdministrator::query()->create(['user_id' => $administrator->getKey()]);

    $this->actingAs($administrator)
        ->get(route('platform.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('platform/Dashboard'));
});

test('local platform demo remains accessible before two factor setup', function () {
    config(['app.env' => 'local']);
    $administrator = User::factory()->create();
    PlatformAdministrator::query()->create(['user_id' => $administrator->getKey()]);

    $this->actingAs($administrator)
        ->get(route('platform.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('platform/Dashboard'));
});

test('production platform access fails closed if two factor is disabled in configuration', function () {
    config(['app.env' => 'production', 'fortify.features' => []]);
    $administrator = User::factory()->create();
    PlatformAdministrator::query()->create(['user_id' => $administrator->getKey()]);

    $this->actingAs($administrator)
        ->get(route('platform.dashboard'))
        ->assertForbidden();
});
