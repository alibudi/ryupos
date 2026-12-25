<?php

namespace App\Http\Controllers\Modules\Subscription;

use App\Http\Controllers\Controller;
use App\Modules\Subscription\Actions\RecordVerifiedPayment;
use App\Modules\Subscription\Services\PaymentProviderRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class PaymentWebhookController extends Controller
{
    public function __invoke(Request $request, string $providerCode, PaymentProviderRegistry $providers, RecordVerifiedPayment $recordPayment): JsonResponse
    {
        $provider = $providers->configuredProvider();

        if ($provider === null || $providerCode !== config('subscription.provider')) {
            return response()->json(['status' => 'unavailable'], 503);
        }

        if (strlen($request->getContent()) > 262144) {
            return response()->json(['status' => 'payload_too_large'], 413);
        }

        $headers = [];

        foreach ($request->headers->all() as $name => $values) {
            if (in_array(Str::lower($name), ['authorization', 'cookie', 'set-cookie'], true)) {
                continue;
            }

            $headers[$name] = implode(',', $values);
        }

        try {
            $verifiedEvent = $provider->verifyWebhook($request->getContent(), $headers);
        } catch (Throwable) {
            return response()->json(['status' => 'verification_failed'], 401);
        }

        if ($verifiedEvent->providerCode !== $providerCode) {
            return response()->json(['status' => 'provider_mismatch'], 401);
        }

        $result = $recordPayment->handle($verifiedEvent);

        return response()->json([
            'status' => $result->status,
            'invoice_id' => $result->invoiceId,
        ], in_array($result->status, ['amount_or_currency_mismatch', 'missing_provider_payment_id'], true) ? 422 : 200);
    }
}
