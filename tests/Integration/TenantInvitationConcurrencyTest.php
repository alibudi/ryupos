<?php

use App\Core\Tenancy\Actions\AcceptTenantInvitation;
use App\Core\Tenancy\Actions\CreateTenantInvitation;
use App\Core\Tenancy\Actions\OnboardTenantWorkspace;
use App\Core\Tenancy\TenantContext;
use App\Models\Core\Authorization\Models\BranchRoleAssignment;
use App\Models\Core\Authorization\Models\Permission;
use App\Models\Core\Authorization\Models\TenantRole;
use App\Models\Core\Tenancy\Models\TenantMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

test('concurrent acceptance of the same invitation succeeds exactly once with one membership and one branch assignment', function () {
    if (! function_exists('pcntl_fork')) {
        $this->markTestSkipped('The approved MariaDB concurrency gate requires pcntl.');
    }

    Notification::fake();
    $owner = User::factory()->create(['email_verified_at' => now()]);
    $workspace = app(OnboardTenantWorkspace::class)->handle(
        actor: $owner,
        name: 'Concurrent Invite Cafe',
        slug: 'concurrent-invite-cafe',
        branchName: 'Cabang Utama',
        branchCode: 'CI-01',
        idempotencyKey: 'concurrent-invite-ws-1',
    );
    $workspace['tenant']->forceFill(['status' => 'active'])->save();

    $cashierRole = TenantRole::factory()->for($workspace['tenant'])->branchScoped()->create([
        'name' => 'Cashier',
        'slug' => 'cashier',
        'status' => 'active',
    ]);
    $posRead = Permission::query()->where('code', 'pos.read')->where('scope', 'branch')->firstOrFail();
    $cashierRole->permissions()->attach($posRead->getKey(), [
        'tenant_id' => $workspace['tenant']->getKey(),
        'role_scope' => 'branch',
    ]);

    $context = app(TenantContext::class);
    $context->resolveTenant($workspace['tenant']->fresh(), $workspace['membership'], $owner);

    $invitee = User::factory()->create(['email' => 'race-invitee@example.com', 'email_verified_at' => now()]);
    $created = app(CreateTenantInvitation::class)->handle(
        context: $context,
        email: 'race-invitee@example.com',
        roleId: $cashierRole->getKey(),
        branchId: $workspace['branch']->getKey(),
        dispatchNotification: false,
    );

    $inviteeId = (int) $invitee->getKey();
    $rawToken = $created['raw_token'];
    $barrier = [];
    $children = [];

    for ($index = 0; $index < 2; $index++) {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        expect($pair)->not->toBeFalse();
        $pid = pcntl_fork();
        expect($pid)->toBeGreaterThanOrEqual(0);

        if ($pid === 0) {
            fclose($pair[0]);
            try {
                fread($pair[1], 1);
                DB::purge();
                $freshUser = User::query()->findOrFail($inviteeId);
                app(AcceptTenantInvitation::class)->handle($freshUser, $rawToken);
                fwrite($pair[1], "accepted\n");
                fclose($pair[1]);
                exit(0);
            } catch (ValidationException) {
                fwrite($pair[1], "rejected\n");
                fclose($pair[1]);
                exit(0);
            } catch (Throwable $exception) {
                fwrite($pair[1], 'error:'.get_class($exception).':'.$exception->getMessage()."\n");
                fclose($pair[1]);
                exit(1);
            }
        }

        fclose($pair[1]);
        $barrier[] = $pair[0];
        $children[] = $pid;
    }

    foreach ($barrier as $socket) {
        fwrite($socket, 'x');
    }
    $results = array_map(static fn ($socket): string => trim((string) stream_get_contents($socket)), $barrier);
    foreach ($barrier as $socket) {
        fclose($socket);
    }
    foreach ($children as $pid) {
        pcntl_waitpid($pid, $status);
        expect(pcntl_wifexited($status) && pcntl_wexitstatus($status) === 0)->toBeTrue(implode(' | ', $results));
    }

    expect(count(array_filter($results, static fn (string $r): bool => $r === 'accepted')))->toBe(1)
        ->and(count(array_filter($results, static fn (string $r): bool => $r === 'rejected')))->toBe(1)
        ->and(TenantMembership::query()->where('tenant_id', $workspace['tenant']->getKey())->where('user_id', $inviteeId)->count())->toBe(1)
        ->and(BranchRoleAssignment::query()->where('tenant_id', $workspace['tenant']->getKey())->where('branch_id', $workspace['branch']->getKey())->where('tenant_role_id', $cashierRole->getKey())->count())->toBe(1);
});
