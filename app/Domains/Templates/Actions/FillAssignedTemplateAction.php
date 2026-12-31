<?php

declare(strict_types=1);

namespace App\Domains\Templates\Actions;

use App\Domains\Templates\DTO\SaveFormEntryAnswerData;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Exceptions\FormEntryAnswerCannotBeSavedException;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Support\SurveyJsTemplateMapper;
use Illuminate\Support\Facades\DB;

/**
 * Saves the SurveyJS answers of an assigned template (`field_{id}` => raw value).
 * Only the template's own answerable fields are read from the input; an explicitly empty optional field
 * clears its saved answer. Nothing is saved when any field fails validation.
 */
final class FillAssignedTemplateAction
{
    public function __construct(
        private readonly FormEntryService $entries,
        private readonly SurveyJsTemplateMapper $mapper,
    ) {}

    /**
     * @param  array<string, mixed>  $answers
     * @return array<string, string> messages keyed by question name (`field_{id}`); empty when saved
     */
    public function execute(FormEntry $entry, int $therapistUserId, array $answers, ?int &$stored = null): array
    {
        $errors = [];
        $stored = 0;

        DB::beginTransaction();

        try {
            // One query for the whole form instead of an exists() per field: each field is visited once,
            // so a field's saved answer cannot change between this read and its own turn in the loop.
            $answeredFieldIds = array_flip(array_map('intval', FormAnswer::query()
                ->where('form_entry_id', (int) $entry->id)
                ->pluck('template_field_id')
                ->all()));

            foreach ($this->entries->visibleAnswerableFields($entry) as $field) {
                if ($this->entries->fieldIsReadOnlyOnEntry($entry, $field)) {
                    continue;
                }

                $type = TemplateFieldType::from($field->type);
                $name = 'field_'.(int) $field->id;
                $value = $this->mapper->serializeValue($type, $answers[$name] ?? null);
                $emptyList = in_array($value, ['[]', '{}'], true);
                if (! array_key_exists($name, $answers) && $entry->answers->contains('template_field_id', $field->id)) {
                    continue;
                }
                $hasAnswer = isset($answeredFieldIds[(int) $field->id]);

                try {
                    if (($value === '' || $emptyList) && ! $field->required) {
                        if ($hasAnswer) {
                            $this->entries->deleteAnswer((int) $entry->id, (int) $field->id, $therapistUserId);
                        }

                        continue;
                    }

                    $saved = $this->entries->saveAnswer(new SaveFormEntryAnswerData(
                        formEntryId: (int) $entry->id,
                        templateFieldId: (int) $field->id,
                        value: $value,
                        therapistUserId: $therapistUserId,
                    ));
                    $stored += $type === TemplateFieldType::Grid
                        ? array_sum(array_map('count', json_decode($saved->value, true, flags: JSON_THROW_ON_ERROR)))
                        : 1;
                } catch (FormEntryAnswerCannotBeSavedException $exception) {
                    $errors[$name] = $exception->getMessage();
                }
            }
        } catch (\Throwable $throwable) {
            DB::rollBack();

            throw $throwable;
        }

        if ($stored === 0 && $errors === []) {
            $errors[''] = __('physio.patients_case_detail_page.empty_submission');
        }

        if ($errors !== []) {
            DB::rollBack();

            return $errors;
        }

        DB::commit();

        return $errors;
    }
}
