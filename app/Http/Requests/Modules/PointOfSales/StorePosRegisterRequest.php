<?php

namespace App\Http\Requests\Modules\PointOfSales;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StorePosRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('tenant.permission', 'pos.registers.manage');
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:64', 'alpha_dash'],
            'name' => ['required', 'string', 'max:120'],
            'warehouse_id' => ['required', 'integer', 'min:1'],
        ];
    }
}
