<?php

namespace App\Http\Requests\Modules\Platform;

use App\Models\Modules\Platform\Models\Plan;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePlanVersionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('platform.admin') ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $plan = $this->route('plan');
        $planId = $plan instanceof Plan ? $plan->getKey() : null;

        return [
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:100', 'alpha_dash:ascii', Rule::unique('plans', 'slug')->ignore($planId)],
            'description' => ['nullable', 'string', 'max:2000'],
            'monthly_price_idr' => ['nullable', 'integer', 'min:1', 'max:1000000000000'],
            'yearly_price_idr' => ['nullable', 'integer', 'min:1', 'max:1000000000000'],
            'module_codes' => ['required', 'array', 'min:1'],
            'module_codes.*' => ['required', 'string', 'distinct:strict', 'exists:platform_modules,code'],
            'entitlements' => ['required', 'array'],
            'limits' => ['required', 'array'],
            'trial_days' => ['required', 'integer', 'between:0,365'],
            'sort_order' => ['required', 'integer', 'between:0,65535'],
            'is_featured' => ['required', 'boolean'],
            'cta_label' => ['required', 'string', 'max:80'],
        ];
    }
}
