<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Inventory\Actions\SeedInventoryDemoData;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

#[Signature('inventory:seed-demo {owner-email : Existing verified user who will own the local demo tenant} {--force : Confirm writing demo records to the configured database}')]
#[Description('Create or reuse a local inventory demo tenant and seed catalog and stock movements.')]
class SeedInventoryDemoCommand extends Command
{
    public function handle(SeedInventoryDemoData $seedDemoData): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Demo inventory data can only be seeded in local or testing environments.');

            return self::FAILURE;
        }

        $email = (string) $this->argument('owner-email');
        $owner = User::query()->where('email', $email)->whereNotNull('email_verified_at')->first();

        if ($owner === null) {
            $this->error('No verified user was found for that email address. Register and verify the user first.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm('Seed or reuse the local demo tenant and inventory records?')) {
            return self::SUCCESS;
        }

        try {
            $result = $seedDemoData->handle($owner);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->error($message);
                }
            }

            return self::FAILURE;
        }

        $this->components->info('Demo inventory data is ready.');
        $this->line('Tenant: '.$result['tenant']->slug);
        $this->line('Branch: '.$result['branch']->slug);
        $this->line('Products: '.$result['products']);

        return self::SUCCESS;
    }
}
