<?php

namespace App\Modules\Subscription\Actions;

use App\Models\Modules\Subscription\Models\SubscriptionInvoice;
use App\Modules\Subscription\Enums\InvoiceStatus;
use App\Modules\Subscription\Services\PaymentProviderRegistry;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use LogicException;
use Throwable;
use UnexpectedValueException;

class ReconcileSubscriptionPayments
{
    public function __construct(
        private PaymentProviderRegistry $providers,
        private RecordVerifiedPayment $recordVerifiedPayment,
    ) {}

    /**
     * @return array{checked: int, processed: int, pending: int, failed: int}
     */
    public function handle(int $limit = 100): array
    {
        if ($limit < 1 || $limit > 1000) {
            throw new InvalidArgumentException('Reconciliation limit must be between 1 and 1000.');
        }

        $provider = $this->providers->configuredProvider();

        if ($provider === null) {
            throw new LogicException('Configure a subscription payment provider before reconciliation.');
        }

        $invoices = SubscriptionInvoice::query()
            ->where('status', InvoiceStatus::Pending)
            ->whereNotNull('due_at')
            ->where('due_at', '<=', now())
            ->orderBy('id')
            ->limit($limit)
            ->get();
        $summary = ['checked' => $invoices->count(), 'processed' => 0, 'pending' => 0, 'failed' => 0];

        foreach ($invoices as $invoice) {
            try {
                $event = $provider->reconcile($invoice);

                if ($event === null) {
                    $summary['pending']++;

                    continue;
                }

                if ($event->invoiceNumber !== $invoice->invoice_number || $event->providerCode !== config('subscription.provider')) {
                    throw new UnexpectedValueException('Payment provider reconciliation result did not match the requested invoice or provider.');
                }

                $result = $this->recordVerifiedPayment->handle($event);

                if (in_array($result->status, ['processed', 'duplicate', 'ignored_final_invoice'], true)) {
                    $summary['processed']++;
                } elseif ($result->status === 'pending') {
                    $summary['pending']++;
                } else {
                    $summary['failed']++;
                }
            } catch (Throwable $exception) {
                Log::warning('Subscription payment reconciliation failed.', [
                    'invoice_id' => $invoice->getKey(),
                    'provider_code' => config('subscription.provider'),
                    'exception' => $exception::class,
                ]);
                $summary['failed']++;
            }
        }

        return $summary;
    }
}
