<?php

declare(strict_types=1);

namespace App\Domains\Templates\Requests;

use App\Domains\Templates\Enums\TemplateFieldType;
use Closure;

/**
 * The physio template editor save (newTemplate_*). A template applies to a case, a session or both.
 */
final class SaveCustomTemplateRules
{
    /**
     * @param  bool  $hasContext  whether the request asks for the case or the session context
     * @return array<string, list<mixed>>
     */
    public static function rules(bool $hasContext): array
    {
        return [
            'newTemplate_name' => ['required', 'string', 'min:1', 'max:255'],
            'newTemplate_appliesToCase' => ['boolean', static function (string $attribute, mixed $value, Closure $fail) use ($hasContext): void {
                if (! $hasContext) {
                    $fail('Select at least one template context.');
                }
            }],
            'newTemplate_appliesToSession' => ['boolean'],
            'newTemplate_allowsRepeat' => ['boolean'],
            'newTemplate_desc' => ['nullable', 'string', 'max:5000'],
            'newTemplate_fields' => ['required', 'array', 'min:1'],
            'newTemplate_fields.*.type' => ['required', TemplateFieldType::validationInRule()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'newTemplate_name.required' => 'Template name is required.',
            'newTemplate_name.min' => 'Template name is required.',
            'newTemplate_name.max' => 'Template name may not exceed 255 characters.',
            'newTemplate_desc.max' => 'Description may not exceed 5000 characters.',
            'newTemplate_fields.required' => 'Add at least one field.',
            'newTemplate_fields.min' => 'Add at least one field.',
            'newTemplate_fields.*.type.required' => 'Field type is required.',
            'newTemplate_fields.*.type.in' => 'Invalid field type selected.',
        ];
    }
}
