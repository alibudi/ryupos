<?php

namespace App\Http\Requests\Modules\Inventory;

use App\Core\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreStockDocumentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Gate::allows('tenant.permission', 'inventory.stocks.post');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $context = app(TenantContext::class);
        $tenantId = $context->tenantId();
        $branchId = $context->branch()?->getKey();

        return [
            'warehouse_id' => ['required', 'integer', Rule::exists('outlet_warehouses', 'warehouse_id')->where('tenant_id', $tenantId)->where('branch_id', $branchId)],
            'type' => ['required', Rule::in(['opening', 'receipt', 'issue'])],
            'reference' => ['nullable', 'string', 'max:120'],
            'source_name' => ['nullable', 'string', 'max:160'],
            'reason' => ['nullable', 'required_if:type,issue', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->where('tenant_id', $tenantId)->where('status', 'active')],
            'items.*.quantity' => ['required', 'string', 'regex:/^(0|[1-9]\d{0,11})(?:\.\d{1,3})?$/'],
        ];
    }
}
