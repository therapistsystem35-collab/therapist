<?php

declare(strict_types=1);

namespace App\Domains\Templates\Requests;

use App\Domains\Templates\Enums\TemplateType;
use Illuminate\Validation\Rule;

/**
 * The admin template create and edit form (`fields`, the optional builder rows, only matter on create). `therapist_id` is an EncryptedId, required when a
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
            'fields' => ['nullable', 'array', 'max:'.PreviewTemplateRules::MAX_FIELDS],
            'fields.*' => ['array'],
            // Length limits stay in TemplateService::normalizeCustomTemplateFields; these only keep nested arrays out of its string casts.
            // Every key the service reads is listed so validated() keeps it.
            'fields.*.type' => ['nullable', 'string'],
            'fields.*.required' => ['nullable'],
            'fields.*.scale_min' => ['nullable'],
            'fields.*.scale_max' => ['nullable'],
            'fields.*.scale_step' => ['nullable'],
            'fields.*.label' => ['nullable', 'string'],
            'fields.*.options' => ['nullable', 'array'],
            'fields.*.options.*' => ['nullable', 'string'],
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
            'name.max' => 'Template name may not exceed 255 characters.',
            'desc.max' => 'Description may not exceed 5000 characters.',
            'type.required' => 'Please select a template type.',
            'type.in' => 'Invalid template type.',
        ];
    }
}
