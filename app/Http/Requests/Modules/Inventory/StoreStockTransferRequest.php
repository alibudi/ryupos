<?php

namespace App\Http\Requests\Modules\Inventory;

use App\Core\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreStockTransferRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Gate::allows('tenant.permission', 'inventory.transfers.manage');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $context = app(TenantContext::class);
        $warehouseRule = fn () => Rule::exists('outlet_warehouses', 'warehouse_id')
            ->where('tenant_id', $context->tenantId())
            ->where('branch_id', $context->branch()?->getKey());

        return [
            'source_warehouse_id' => ['required', 'integer', $warehouseRule()],
            'destination_warehouse_id' => ['required', 'integer', 'different:source_warehouse_id', $warehouseRule()],
            'reason' => ['required', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:120'],
            'idempotency_key' => ['required', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->where('tenant_id', $context->tenantId())->where('status', 'active')],
            'items.*.quantity' => ['required', 'string', 'regex:/^(0|[1-9]\d{0,11})(?:\.\d{1,3})?$/'],
        ];
    }
}
