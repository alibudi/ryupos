<?php

namespace App\Http\Requests\Modules\Platform;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SaveLandingPageRequest extends FormRequest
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
        return [
            'headline' => ['required', 'string', 'max:180'],
            'subheadline' => ['required', 'string', 'max:500'],
            'cta_label' => ['required', 'string', 'max:80'],
            'cta_url' => ['required', 'url:http,https', 'max:2048'],
            'faq' => ['required', 'array', 'max:20'],
            'faq.*.question' => ['required', 'string', 'max:200'],
            'faq.*.answer' => ['required', 'string', 'max:1000'],
            'contact_email' => ['nullable', 'email', 'max:255'],
        ];
    }
}
