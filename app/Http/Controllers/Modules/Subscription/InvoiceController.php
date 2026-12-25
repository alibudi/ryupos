<?php

namespace App\Http\Controllers\Modules\Subscription;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Modules\Subscription\Models\SubscriptionInvoice;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    public function show(Request $request, TenantContext $context): Response
    {
        $invoiceNumber = $request->route('invoiceNumber');

        abort_unless(is_string($invoiceNumber), 404);
        abort_unless($context->tenantRoleAssignments()->contains(
            fn ($assignment): bool => in_array($assignment->role?->slug, ['owner', 'tenant_owner', 'tenant_admin'], true),
        ), 403);

        $invoice = SubscriptionInvoice::query()
            ->where('tenant_id', $context->tenantId())
            ->where('invoice_number', $invoiceNumber)
            ->firstOrFail();

        return Inertia::render('subscription/Invoice', [
            'invoice' => [
                'number' => $invoice->invoice_number,
                'type' => $invoice->invoice_type,
                'status' => $invoice->status->value,
                'interval' => $invoice->billing_interval->value,
                'amountIdr' => $invoice->amount_idr,
                'currency' => $invoice->currency,
                'plan' => $invoice->plan_snapshot,
                'dueAt' => $invoice->due_at?->toIso8601String(),
                'paidAt' => $invoice->paid_at?->toIso8601String(),
            ],
        ]);
    }
}
