<?php

namespace App\Http\Requests\Modules\Inventory;

use App\Core\Tenancy\TenantContext;
use App\Models\Modules\Inventory\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Gate::allows('tenant.permission', 'inventory.products.manage');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->tenantId();
        $product = $this->route('product');
        $productId = $product instanceof Product ? $product->getKey() : null;

        return [
            'name' => ['required', 'string', 'max:180'],
            'sku' => ['required', 'string', 'max:100', Rule::unique('products', 'sku')->where('tenant_id', $tenantId)->ignore($productId)],
            'barcode' => ['nullable', 'string', 'max:100', Rule::unique('products', 'barcode')->where('tenant_id', $tenantId)->ignore($productId)],
            'product_category_id' => ['nullable', Rule::exists('product_categories', 'id')->where('tenant_id', $tenantId)],
            'inventory_unit_id' => ['required', 'integer', Rule::exists('inventory_units', 'id')->where('tenant_id', $tenantId)->where('status', 'active')],
            'purchase_price_idr' => ['required', 'integer', 'min:0'],
            'selling_price_idr' => ['required', 'integer', 'min:0'],
            'tax_rate_basis_points' => ['sometimes', 'integer', 'min:0', 'max:10000'],
        ];
    }
}
