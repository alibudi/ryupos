<?php

namespace App\Http\Requests\Modules\PointOfSales;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ClosePosShiftRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Gate::allows('tenant.permission', 'pos.shifts.close');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'counted_closing_cash_idr' => ['required', 'integer', 'min:0'],
        ];
    }

    public function countedCashIdr(): int
    {
        return (int) $this->validated('counted_closing_cash_idr');
    }
}
