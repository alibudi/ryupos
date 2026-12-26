<?php

namespace App\Http\Requests\Modules\PointOfSales;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreSaleReturnRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Gate::allows('tenant.permission', 'pos.returns.manage');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:255'],
            'idempotency_key' => ['required', 'uuid', 'max:100'],
            'payment_confirmed' => ['sometimes', 'boolean'],
            'refund_reference' => ['nullable', 'string', 'max:120'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.sale_item_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'string', 'regex:/^(0|[1-9]\d{0,11})(?:\.\d{1,3})?$/'],
            'items.*.restock' => ['required', 'boolean'],
        ];
    }

    /** @return array{sale_id: int, reason: string, idempotency_key: string, payment_confirmed: bool, refund_reference: string|null, items: array<int, array{sale_item_id: int, quantity: string, restock: bool}>} */
    public function saleReturnData(): array
    {
        $validated = $this->validated();

        return [
            'sale_id' => (int) $this->route('sale'),
            'reason' => $validated['reason'],
            'idempotency_key' => $validated['idempotency_key'],
            'payment_confirmed' => $this->boolean('payment_confirmed'),
            'refund_reference' => $validated['refund_reference'] ?? null,
            'items' => array_map(static fn (array $item): array => [
                'sale_item_id' => (int) $item['sale_item_id'],
                'quantity' => $item['quantity'],
                'restock' => (bool) $item['restock'],
            ], $validated['items']),
        ];
    }
}
