<?php

namespace App\Http\Requests\Modules\PointOfSales;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StorePosCashMovementRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Gate::allows('tenant.permission', 'pos.cash.movements.manage');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'shift_id' => ['required', 'integer', 'min:1'],
            'kind' => ['required', 'in:cash_in,cash_out'],
            'amount_idr' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:255'],
            'idempotency_key' => ['required', 'uuid', 'max:100'],
        ];
    }

    /** @return array{shift_id: int, kind: string, amount_idr: int, reason: string, idempotency_key: string} */
    public function movementData(): array
    {
        $data = $this->validated();
        $data['shift_id'] = (int) $data['shift_id'];
        $data['amount_idr'] = (int) $data['amount_idr'];

        return $data;
    }
}
