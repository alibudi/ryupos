<?php

namespace App\Http\Requests\Modules\PointOfSales;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class CompleteSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('tenant.permission', 'pos.checkout');
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'shift_id' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999.999'],
            'items.*.discount_idr' => ['sometimes', 'integer', 'min:0', 'max:9000000000000000'],
            'payment_method' => ['required', 'in:cash,qris,debit,transfer'],
            'cash_received_idr' => ['required_if:payment_method,cash', 'nullable', 'integer', 'min:0', 'max:9000000000000000'],
            'payment_confirmed' => ['exclude_unless:payment_method,qris,debit,transfer', 'accepted'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
        ];
    }

    /** @return array{shift_id: int, idempotency_key: string, items: array<int, array{product_id: int, quantity: string, discount_idr: int}>, payment_method: string, cash_received_idr?: int|null, payment_reference?: string|null} */
    public function saleData(): array
    {
        $validated = $this->validated();
        $data = [
            'shift_id' => (int) $validated['shift_id'],
            'idempotency_key' => (string) $validated['idempotency_key'],
            'items' => array_map(static fn (array $item): array => [
                'product_id' => (int) $item['product_id'],
                'quantity' => (string) $item['quantity'],
                'discount_idr' => (int) ($item['discount_idr'] ?? 0),
            ], $validated['items']),
            'payment_method' => (string) $validated['payment_method'],
        ];

        if (array_key_exists('cash_received_idr', $validated)) {
            $data['cash_received_idr'] = $validated['cash_received_idr'] === null
                ? null
                : (int) $validated['cash_received_idr'];
        }

        if (array_key_exists('payment_reference', $validated)) {
            $data['payment_reference'] = $validated['payment_reference'] === null
                ? null
                : (string) $validated['payment_reference'];
        }

        return $data;
    }
}
