<?php

namespace App\Console\Commands\Modules\Subscription;

use App\Models\Modules\Subscription\Models\SubscriptionInvoice;
use App\Modules\Subscription\Enums\InvoiceStatus;
use App\Notifications\SubscriptionInvoiceDueSoon;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

#[Signature('subscription:send-invoice-reminders {--limit=500 : Maximum invoices to process (1-1000)}')]
#[Description('Queue one reminder for each pending invoice around fifteen days before its due date')]
class SendSubscriptionInvoiceReminders extends Command
{
    public function handle(): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);

        if ($limit === false || $limit < 1 || $limit > 1000) {
            $this->error('The --limit option must be an integer between 1 and 1000.');

            return self::INVALID;
        }

        $now = now();
        $invoices = SubscriptionInvoice::query()
            ->where('status', InvoiceStatus::Pending)
            ->whereBetween('due_at', [$now->copy()->addDays(14)->startOfDay(), $now->copy()->addDays(15)->endOfDay()])
            ->whereNull('reminder_15_days_sent_at')
            ->orderBy('due_at')
            ->limit($limit)
            ->get();
        $queued = 0;
        $failed = 0;

        foreach ($invoices as $invoice) {
            try {
                DB::transaction(function () use ($invoice, &$queued): void {
                    $lockedInvoice = SubscriptionInvoice::query()
                        ->whereKey($invoice->getKey())
                        ->lockForUpdate()
                        ->first();

                    if ($lockedInvoice === null
                        || $lockedInvoice->status !== InvoiceStatus::Pending
                        || $lockedInvoice->reminder_15_days_sent_at !== null
                    ) {
                        return;
                    }

                    $user = $lockedInvoice->createdByUser;

                    if ($user === null) {
                        return;
                    }

                    $user->notify(new SubscriptionInvoiceDueSoon($lockedInvoice));
                    $lockedInvoice->forceFill(['reminder_15_days_sent_at' => now()])->save();
                    $queued++;
                }, 3);
            } catch (Throwable $exception) {
                report($exception);
                $failed++;
            }
        }

        $this->table(['Matched', 'Queued', 'Failed'], [[$invoices->count(), $queued, $failed]]);

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
