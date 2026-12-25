<?php

namespace App\Http\Requests\Modules\Inventory;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class RejectStockTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('tenant.permission', 'inventory.transfers.manage');
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:255']];
    }
}
