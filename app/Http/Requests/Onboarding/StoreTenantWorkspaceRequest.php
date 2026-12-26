<?php

namespace App\Http\Requests\Onboarding;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class StoreTenantWorkspaceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->hasVerifiedEmail();
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if (is_string($this->input('slug'))) {
            $updates['slug'] = Str::lower(trim($this->input('slug')));
        }

        if (is_string($this->input('branch_code'))) {
            $updates['branch_code'] = Str::upper(trim($this->input('branch_code')));
        }

        if (is_string($this->input('name'))) {
            $updates['name'] = trim($this->input('name'));
        }

        if (is_string($this->input('branch_name'))) {
            $updates['branch_name'] = trim($this->input('branch_name'));
        }

        if (is_string($this->input('idempotency_key'))) {
            $updates['idempotency_key'] = trim($this->input('idempotency_key'));
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'slug' => ['required', 'string', 'min:2', 'max:64', 'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/'],
            'branch_name' => ['required', 'string', 'min:2', 'max:120'],
            'branch_code' => ['required', 'string', 'min:2', 'max:32', 'regex:/^[A-Z0-9](?:[A-Z0-9-]*[A-Z0-9])?$/'],
            'idempotency_key' => ['required', 'string', 'min:8', 'max:128', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.regex' => 'Slug workspace hanya boleh berisi huruf kecil, angka, dan tanda hubung.',
            'branch_code.regex' => 'Kode cabang hanya boleh berisi huruf besar, angka, dan tanda hubung.',
            'idempotency_key.required' => 'Kunci permintaan tidak valid. Muat ulang halaman lalu coba kembali.',
            'idempotency_key.regex' => 'Format kunci permintaan tidak valid.',
        ];
    }
}
