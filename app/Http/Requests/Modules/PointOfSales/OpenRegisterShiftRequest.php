<?php

namespace App\Http\Requests\Modules\PointOfSales;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class OpenRegisterShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('tenant.permission', 'pos.shifts.open');
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'register_id' => ['required', 'integer', 'min:1'],
            'opening_cash_idr' => ['required', 'integer', 'min:0', 'max:9000000000000000'],
        ];
    }
}
