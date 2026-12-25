<?php

namespace App\Http\Requests\Modules\Inventory;

use App\Core\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateWarehouseRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Gate::allows('tenant.permission', 'inventory.warehouses.manage');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->tenantId();

        return [
            'code' => ['required', 'string', 'max:64', Rule::unique('warehouses', 'code')->where('tenant_id', $tenantId)->ignore($this->route('warehouse'))],
            'name' => ['required', 'string', 'max:120'],
        ];
    }
}
