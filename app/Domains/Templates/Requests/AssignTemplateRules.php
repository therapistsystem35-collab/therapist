<?php

declare(strict_types=1);

namespace App\Domains\Templates\Requests;

/**
 * Assign a template to a case or a session, and fill it (physio case page). `template_id` is an EncryptedId.
 */
final class AssignTemplateRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return ['template_id' => ['required', 'string']];
    }

    /**
     * Fill an assigned template: `answers` maps the SurveyJS question names (`field_{id}`) to their values.
     * Only the template's own answerable fields are read from it.
     *
     * Each answer is a scalar, null, or a flat array of scalars (multi-choice); only declared grid fields accept rows of scalar cells.
     *
     * @param  list<string>  $gridNames
     * @return array<string, list<string|\Closure>>
     */
    public static function fillRules(array $gridNames = []): array
    {
        return [
            'answers' => ['present', 'array'],
            'answers.*' => [static function (string $attribute, mixed $value, \Closure $fail) use ($gridNames): void {
                if (in_array($attribute, $gridNames, true) && is_array($value)) {
                    foreach ($value as $row) {
                        if (! is_array($row) || array_filter($row, static fn ($v) => $v !== null && ! is_scalar($v)) !== []) {
                            $fail(__('physio.patients_case_detail_page.invalid_answer'));

                            return;
                        }
                    }

                    return;
                }
                $flat = $value === null || is_scalar($value)
                    || (is_array($value) && array_is_list($value) && array_filter($value, static fn (mixed $item): bool => ! is_scalar($item) && $item !== null) === []);
                if (! $flat) {
                    $fail(__('physio.patients_case_detail_page.invalid_answer'));
                }
            }],
        ];
    }
}
