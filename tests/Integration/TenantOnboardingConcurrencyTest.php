<?php

use App\Core\Tenancy\Actions\OnboardTenantWorkspace;
use App\Models\Core\Authorization\Models\BranchRoleAssignment;
use App\Models\Core\Authorization\Models\TenantRoleAssignment;
use App\Models\Core\Organization\Models\Branch;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Core\Tenancy\Models\TenantMembership;
use App\Models\Core\Tenancy\Models\TenantOnboardingRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('concurrent onboarding requests with the same user and idempotency key create exactly one workspace', function () {
    if (! function_exists('pcntl_fork')) {
        $this->markTestSkipped('The approved MariaDB concurrency gate requires pcntl.');
    }

    $user = User::factory()->create(['email_verified_at' => now()]);
    $userId = (int) $user->getKey();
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
                $freshUser = User::query()->findOrFail($userId);
                $result = app(OnboardTenantWorkspace::class)->handle(
                    actor: $freshUser,
                    name: 'Concurrent Cafe',
                    slug: 'concurrent-cafe',
                    branchName: 'Cabang Utama',
                    branchCode: 'CC-01',
                    idempotencyKey: 'concurrent-onboard-key-1',
                );
                fwrite($pair[1], ($result['replayed'] ? 'replayed' : 'created').':'.$result['tenant']->getKey()."\n");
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
        expect(pcntl_wifexited($status) && pcntl_wexitstatus($status) === 0)->toBeTrue();
    }

    $statuses = array_map(static fn (string $line): string => explode(':', $line)[0], $results);
    $tenantIds = array_unique(array_map(static fn (string $line): string => explode(':', $line)[1] ?? '', $results));

    expect($statuses)->toContain('created', 'replayed')
        ->and(count($tenantIds))->toBe(1)
        ->and(Tenant::query()->where('slug', 'concurrent-cafe')->count())->toBe(1)
        ->and(Branch::query()->count())->toBe(1)
        ->and(TenantMembership::query()->where('user_id', $userId)->count())->toBe(1)
        ->and(TenantRoleAssignment::query()->count())->toBe(1)
        ->and(BranchRoleAssignment::query()->count())->toBe(1)
        ->and(TenantOnboardingRequest::query()->where('user_id', $userId)->count())->toBe(1);
});
