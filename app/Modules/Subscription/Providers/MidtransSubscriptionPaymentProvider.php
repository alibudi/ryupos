<?php

namespace App\Modules\Subscription\Providers;

use App\Models\Modules\Subscription\Models\SubscriptionInvoice;
use App\Models\User;
use App\Modules\Subscription\Contracts\SubscriptionPaymentProvider;
use App\Modules\Subscription\Data\HostedCheckoutSession;
use App\Modules\Subscription\Data\VerifiedPaymentEvent;
use App\Modules\Subscription\Enums\PaymentOutcome;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use UnexpectedValueException;

class MidtransSubscriptionPaymentProvider implements SubscriptionPaymentProvider
{
    private const PROVIDER_CODE = 'midtrans';

    public function createCheckout(SubscriptionInvoice $invoice): HostedCheckoutSession
    {
        return DB::transaction(function () use ($invoice): HostedCheckoutSession {
            $lockedInvoice = SubscriptionInvoice::query()
                ->whereKey($invoice->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedInvoice->checkout_url !== null && $lockedInvoice->payment_provider_code === self::PROVIDER_CODE) {
                return new HostedCheckoutSession(
                    self::PROVIDER_CODE,
                    (string) $lockedInvoice->payment_provider_reference,
                    $lockedInvoice->checkout_url,
                    null,
                );
            }

            $requestData = [
                'transaction_details' => [
                    'order_id' => $lockedInvoice->invoice_number,
                    'gross_amount' => $lockedInvoice->amount_idr,
                ],
                'item_details' => [[
                    'id' => 'subscription-'.$lockedInvoice->plan_version_id,
                    'price' => $lockedInvoice->amount_idr,
                    'quantity' => 1,
                    'name' => mb_substr((string) ($lockedInvoice->plan_snapshot['plan_name'] ?? 'Subscription'), 0, 50),
                ]],
            ];
            $customerDetails = $this->customerDetails($lockedInvoice);

            if ($customerDetails !== null) {
                $requestData['customer_details'] = $customerDetails;
            }

            $response = $this->request()->post($this->snapBaseUrl().'/snap/v1/transactions', $requestData);

            if (! $response->successful()) {
                throw new RuntimeException('Midtrans could not create a hosted checkout session.');
            }

            $providerReference = $response->json('token');
            $checkoutUrl = $response->json('redirect_url');

            if (! is_string($providerReference) || $providerReference === '' || ! is_string($checkoutUrl) || ! $this->isValidCheckoutUrl($checkoutUrl)) {
                throw new UnexpectedValueException('Midtrans returned an invalid hosted checkout session.');
            }

            $lockedInvoice->forceFill([
                'payment_provider_code' => self::PROVIDER_CODE,
                'payment_provider_reference' => $providerReference,
                'checkout_url' => $checkoutUrl,
            ])->save();

            return new HostedCheckoutSession(self::PROVIDER_CODE, $providerReference, $checkoutUrl, null);
        }, 3);
    }

    /** @param array<string, string> $headers */
    public function verifyWebhook(string $rawBody, array $headers): VerifiedPaymentEvent
    {
        $payload = json_decode($rawBody, true);

        if (! is_array($payload)) {
            throw new UnexpectedValueException('Midtrans webhook body must be a JSON object.');
        }

        $signatureSecret = $this->signatureSecretKey();
        $orderId = $this->requiredString($payload, 'order_id');
        $statusCode = $this->requiredString($payload, 'status_code');
        $grossAmount = $this->requiredString($payload, 'gross_amount');
        $providedSignature = $this->requiredString($payload, 'signature_key');
        $expectedSignature = hash('sha512', $orderId.$statusCode.$grossAmount.$signatureSecret);

        if (! hash_equals($expectedSignature, strtolower($providedSignature))) {
            throw new UnexpectedValueException('Midtrans webhook signature is invalid.');
        }

        return $this->eventFromPayload($payload);
    }

    public function reconcile(SubscriptionInvoice $invoice): ?VerifiedPaymentEvent
    {
        $response = $this->request()->get($this->coreBaseUrl().'/v2/'.rawurlencode($invoice->invoice_number).'/status');

        if ($response->status() === 404) {
            return null;
        }

        if (! $response->successful()) {
            throw new RuntimeException('Midtrans transaction status could not be retrieved.');
        }

        $payload = $response->json();

        if (! is_array($payload) || ($payload['order_id'] ?? null) !== $invoice->invoice_number) {
            throw new UnexpectedValueException('Midtrans status response did not match the requested invoice.');
        }

        return $this->eventFromPayload($payload);
    }

    /** @param array<string, mixed> $payload */
    private function eventFromPayload(array $payload): VerifiedPaymentEvent
    {
        $orderId = $this->requiredString($payload, 'order_id');
        $transactionId = $this->requiredString($payload, 'transaction_id');
        $statusCode = $this->requiredString($payload, 'status_code');
        $transactionStatus = strtolower($this->requiredString($payload, 'transaction_status'));
        $grossAmount = $this->requiredString($payload, 'gross_amount');
        $currency = strtoupper($this->requiredString($payload, 'currency'));
        $fraudStatus = isset($payload['fraud_status']) && is_string($payload['fraud_status'])
            ? strtolower($payload['fraud_status'])
            : null;
        $outcome = $this->outcome($transactionStatus, $statusCode, $fraudStatus);
        $safeMetadata = [
            'transaction_status' => $transactionStatus,
            'payment_type' => is_string($payload['payment_type'] ?? null) ? $payload['payment_type'] : null,
            'fraud_status' => $fraudStatus,
        ];

        return new VerifiedPaymentEvent(
            self::PROVIDER_CODE,
            $transactionId.':'.$transactionStatus.':'.$statusCode.':'.($fraudStatus ?? 'not_applicable'),
            'transaction.'.$transactionStatus,
            $orderId,
            $outcome,
            $this->amountIdr($grossAmount),
            $currency,
            $outcome === PaymentOutcome::Succeeded ? $transactionId : null,
            $safeMetadata,
        );
    }

    private function outcome(string $status, string $statusCode, ?string $fraudStatus): PaymentOutcome
    {
        if ($statusCode === '200' && in_array($status, ['capture', 'settlement'], true)) {
            if ($fraudStatus === null || $fraudStatus === 'accept') {
                return PaymentOutcome::Succeeded;
            }

            return $fraudStatus === 'deny' ? PaymentOutcome::Failed : PaymentOutcome::Pending;
        }

        if (in_array($status, ['deny', 'cancel', 'expire', 'expired', 'failure'], true)) {
            return PaymentOutcome::Failed;
        }

        return PaymentOutcome::Pending;
    }

    private function request(): PendingRequest
    {
        $serverKey = config('subscription.midtrans.server_key');
        $timeout = config('subscription.midtrans.timeout', 10);

        if (! is_string($serverKey) || $serverKey === '') {
            throw new RuntimeException('Configure the Midtrans server key before processing subscription payments.');
        }

        if (! is_int($timeout) || $timeout < 1 || $timeout > 60) {
            throw new InvalidArgumentException('Midtrans timeout must be between 1 and 60 seconds.');
        }

        return Http::acceptJson()
            ->asJson()
            ->withBasicAuth($serverKey, '')
            ->connectTimeout(min(5, $timeout))
            ->timeout($timeout);
    }

    private function snapBaseUrl(): string
    {
        return $this->isProduction()
            ? 'https://app.midtrans.com'
            : 'https://app.sandbox.midtrans.com';
    }

    private function coreBaseUrl(): string
    {
        return $this->isProduction()
            ? 'https://api.midtrans.com'
            : 'https://api.sandbox.midtrans.com';
    }

    private function isProduction(): bool
    {
        $environment = config('subscription.midtrans.environment', 'sandbox');

        if (! in_array($environment, ['sandbox', 'production'], true)) {
            throw new InvalidArgumentException('Midtrans environment must be sandbox or production.');
        }

        return $environment === 'production';
    }

    private function signatureSecretKey(): string
    {
        $signatureSecret = config('subscription.midtrans.signature_secret_key');

        if (! is_string($signatureSecret) || $signatureSecret === '') {
            throw new RuntimeException('Configure the Midtrans signature secret key before accepting payment notifications.');
        }

        return $signatureSecret;
    }

    /** @return array{name: string, email: string}|null */
    private function customerDetails(SubscriptionInvoice $invoice): ?array
    {
        $user = User::query()->find($invoice->created_by_user_id);

        if ($user === null) {
            return null;
        }

        return [
            'name' => mb_substr($user->name, 0, 50),
            'email' => $user->email,
        ];
    }

    /** @param array<string, mixed> $payload */
    private function requiredString(array $payload, string $key): string
    {
        $value = $payload[$key] ?? null;

        if (! is_string($value) || $value === '') {
            throw new UnexpectedValueException("Midtrans payment payload is missing {$key}.");
        }

        return $value;
    }

    private function amountIdr(string $grossAmount): int
    {
        if (preg_match('/^(\d{1,18})(?:\.(\d{1,2}))?$/', $grossAmount, $matches) !== 1
            || (isset($matches[2]) && trim($matches[2], '0') !== '')
        ) {
            throw new UnexpectedValueException('Midtrans payment amount must be a whole IDR amount.');
        }

        return (int) $matches[1];
    }

    private function isValidCheckoutUrl(string $checkoutUrl): bool
    {
        $host = parse_url($checkoutUrl, PHP_URL_HOST);

        return parse_url($checkoutUrl, PHP_URL_SCHEME) === 'https'
            && in_array($host, ['app.midtrans.com', 'app.sandbox.midtrans.com'], true);
    }
}
