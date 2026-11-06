<?php

declare(strict_types=1);

namespace App\Domains\Templates\Requests;

use App\Domains\Templates\Enums\TemplateType;
use Illuminate\Validation\Rule;

/**
 * The admin template create and edit form. `therapist_id` is an EncryptedId, required when a
 * therapist owns the template.
 */
final class AdminTemplateRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'owner_type' => ['required', 'string', Rule::in(['admin', 'therapist'])],
            'therapist_id' => ['nullable', 'string', 'required_if:owner_type,therapist'],
            'name' => ['required', 'string', 'min:1', 'max:255'],
            'desc' => ['required', 'string', 'min:1', 'max:5000'],
            'type' => ['required', 'string', Rule::in(TemplateType::values())],
            'applies_to_case' => ['boolean'],
            'applies_to_session' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'owner_type.required' => 'Please choose who owns this template.',
            'therapist_id.required_if' => 'Please select an active therapist.',
            'name.required' => 'Template name is required.',
            'desc.required' => 'Description is required.',
            'type.required' => 'Please select a template type.',
        ];
    }
}
