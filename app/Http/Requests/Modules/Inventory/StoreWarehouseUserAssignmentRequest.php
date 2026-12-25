<?php

namespace App\Http\Requests\Modules\Inventory;

use App\Core\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreWarehouseUserAssignmentRequest extends FormRequest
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
        return [
            'tenant_membership_id' => [
                'required',
                'integer',
                Rule::exists('tenant_memberships', 'id')
                    ->where('tenant_id', app(TenantContext::class)->tenantId())
                    ->where('status', 'active'),
            ],
        ];
    }
}
