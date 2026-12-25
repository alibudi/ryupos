<?php

namespace App\Console\Commands;

use App\Models\Modules\Platform\Models\PlatformAdministrator;
use App\Models\Modules\Platform\Models\PlatformAuditEvent;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('platform:administrator {action : grant or revoke} {email : Existing verified user email}')]
#[Description('Grant or revoke platform administrator access for an existing user.')]
class ManagePlatformAdministrator extends Command
{
    public function handle(): int
    {
        $action = $this->argument('action');
        $email = $this->argument('email');
        $user = User::query()->where('email', $email)->whereNotNull('email_verified_at')->first();

        if (! in_array($action, ['grant', 'revoke'], true)) {
            $this->error('Action must be grant or revoke.');

            return self::INVALID;
        }

        if ($user === null) {
            $this->error('No verified user was found for that email address.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($action, $user): void {
            $wasAdministrator = PlatformAdministrator::query()->where('user_id', $user->getKey())->exists();

            if ($action === 'grant') {
                PlatformAdministrator::query()->firstOrCreate([
                    'user_id' => $user->getKey(),
                ]);
            } else {
                PlatformAdministrator::query()->where('user_id', $user->getKey())->delete();
            }

            PlatformAuditEvent::query()->create([
                'event_type' => "platform.administrator.{$action}",
                'subject_type' => User::class,
                'subject_id' => $user->getKey(),
                'before_values' => ['is_platform_administrator' => $wasAdministrator],
                'after_values' => ['is_platform_administrator' => $action === 'grant'],
                'reason' => 'Granted or revoked through the platform administrator Artisan command.',
            ]);
        });

        $this->components->info('Platform administrator access updated.');

        return self::SUCCESS;
    }
}
