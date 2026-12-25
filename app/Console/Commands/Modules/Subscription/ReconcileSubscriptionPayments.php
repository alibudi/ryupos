<?php

namespace App\Console\Commands\Modules\Subscription;

use App\Modules\Subscription\Actions\ReconcileSubscriptionPayments as ReconcilePayments;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use LogicException;

#[Signature('subscription:reconcile-payments {--limit=100 : Maximum overdue invoices to reconcile (1-1000)}')]
#[Description('Reconcile overdue subscription invoices with the configured payment provider')]
class ReconcileSubscriptionPayments extends Command
{
    public function handle(ReconcilePayments $reconciliation): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);

        if ($limit === false || $limit < 1 || $limit > 1000) {
            $this->error('The --limit option must be an integer between 1 and 1000.');

            return self::INVALID;
        }

        try {
            $summary = $reconciliation->handle($limit);
        } catch (LogicException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->table(['Checked', 'Processed', 'Pending', 'Failed'], [[
            $summary['checked'],
            $summary['processed'],
            $summary['pending'],
            $summary['failed'],
        ]]);

        return $summary['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
