<?php

namespace App\Http\Requests\Modules\Subscription;

use App\Core\Tenancy\TenantContext;
use App\Modules\Subscription\Enums\BillingInterval;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StartSubscriptionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $context = app(TenantContext::class);

        return $this->user() !== null
            && $context->tenantId() !== null
            && $context->belongsToUser($this->user())
            && $context->tenantRoleAssignments()->contains(fn ($assignment): bool => in_array($assignment->role?->slug, ['owner', 'tenant_owner', 'tenant_admin'], true));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'plan_version_id' => ['required', 'integer', 'exists:plan_versions,id'],
            'billing_interval' => ['required', 'string', 'in:'.implode(',', array_column(BillingInterval::cases(), 'value'))],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ];
    }
}
