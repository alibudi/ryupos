<?php

use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Core\Tenancy\Models\TenantMembership;
use App\Models\Modules\Platform\Models\PlatformAdministrator;
use App\Models\Modules\Platform\Models\PlatformAuditEvent;
use App\Models\User;
use Database\Seeders\LocalDemoEnvironmentSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

test('local demo seeder creates platform and tenant users with scoped inventory access idempotently', function () {
    config([
        'demo.admin_email' => 'demo.admin@example.test',
        'demo.manager_email' => 'demo.manager@example.test',
        'demo.warehouse_staff_email' => 'demo.warehouse@example.test',
        'demo.cashier_email' => 'demo.cashier@example.test',
        'demo.account_password' => 'a-private-test-password-with-16-chars',
    ]);

    $seeder = app(LocalDemoEnvironmentSeeder::class);
    $seeder->run();
    $seeder->run();

    $administrator = User::query()->where('email', 'demo.admin@example.test')->firstOrFail();
    $tenant = Tenant::query()->where('slug', 'gotaro-demo')->firstOrFail();

    expect(Hash::check('a-private-test-password-with-16-chars', $administrator->password))->toBeTrue()
        ->and($administrator->email_verified_at)->not->toBeNull()
        ->and(PlatformAdministrator::query()->where('user_id', $administrator->getKey())->exists())->toBeTrue()
        ->and(PlatformAuditEvent::query()->where('event_type', 'platform.administrator.grant')->count())->toBe(1)
        ->and(User::query()->count())->toBe(4)
        ->and(TenantMembership::query()->where('tenant_id', $tenant->getKey())->count())->toBe(4)
        ->and(DB::table('warehouse_user_assignments')->where('tenant_id', $tenant->getKey())->count())->toBe(4)
        ->and(DB::table('pos_registers')->where('tenant_id', $tenant->getKey())->count())->toBe(1)
        ->and(DB::table('permissions')->where('code', 'pos.checkout')->where('scope', 'branch')->exists())->toBeTrue()
        ->and(DB::table('permissions')->where('code', 'dashboard.read')->where('scope', 'branch')->exists())->toBeTrue()
        ->and(DB::table('permissions')->where('code', 'subscription.billing.manage')->where('scope', 'tenant')->exists())->toBeTrue()
        ->and(DB::table('tenant_roles')->join('tenant_role_permissions', 'tenant_roles.id', '=', 'tenant_role_permissions.tenant_role_id')
            ->join('permissions', 'tenant_role_permissions.permission_id', '=', 'permissions.id')
            ->where('tenant_roles.tenant_id', $tenant->getKey())->where('tenant_roles.slug', 'demo-owner')
            ->where('permissions.code', 'subscription.billing.manage')->exists())->toBeTrue()
        ->and(DB::table('tenant_roles')->join('tenant_role_permissions', 'tenant_roles.id', '=', 'tenant_role_permissions.tenant_role_id')
            ->join('permissions', 'tenant_role_permissions.permission_id', '=', 'permissions.id')
            ->where('tenant_roles.tenant_id', $tenant->getKey())->where('tenant_roles.slug', 'demo-owner')
            ->where('permissions.code', 'inventory.read')->exists())->toBeTrue()
        ->and(DB::table('products')->where('tenant_id', $tenant->getKey())->count())->toBe(8)
        ->and(DB::table('stock_documents')->where('tenant_id', $tenant->getKey())->count())->toBe(3);
});

test('local demo seeder requires a configured password and rejects non-local environments', function () {
    config(['demo.account_password' => null]);

    expect(fn () => app(LocalDemoEnvironmentSeeder::class)->run())->toThrow(RuntimeException::class);
    expect(User::query()->count())->toBe(0);

    config(['demo.account_password' => 'a-private-test-password-with-16-chars']);
    app()->detectEnvironment(static fn (): string => 'production');

    expect(fn () => app(LocalDemoEnvironmentSeeder::class)->run())->toThrow(RuntimeException::class);
    expect(User::query()->count())->toBe(0);
});
