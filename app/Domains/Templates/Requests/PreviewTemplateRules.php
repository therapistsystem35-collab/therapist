<?php

declare(strict_types=1);

namespace App\Domains\Templates\Requests;

/**
 * The physio template editor's live preview: the unsaved builder rows, mapped to SurveyJS without saving.
 * Rows are loose on purpose (a half-written question still previews); only the shape is checked.
 */
final class PreviewTemplateRules
{
    public const MAX_FIELDS = 200;

    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'newTemplate_name' => ['nullable', 'string', 'max:255'],
            'newTemplate_fields' => ['present', 'array', 'max:'.self::MAX_FIELDS],
            'newTemplate_fields.*' => ['array'],
        ];
    }
}
