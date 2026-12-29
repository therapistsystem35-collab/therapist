<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Support\SurveyJsTemplateMapper;
use App\Domains\Templates\Support\SystemTemplateText;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET …/templates/{entry}: one assigned template with its SurveyJS schema and saved answers. */
#[MapOutputName(SnakeCaseMapper::class)]
final class AssignedTemplateData extends Data
{
    /**
     * @param  array<string, mixed>  $schema  SurveyJS JSON
     */
    public function __construct(
        public string $id,
        public string $name,
        public bool $filled,
        public ?string $filledAt,
        public ?string $filledAtLabel,
        public ?string $assignedAt,
        public ?string $assignedAtLabel,
        public bool $readOnly,
        public array $schema,
        /** Answers by question name; an object, so no answers is {} and not []. */
        public object $answers,
    ) {}

    public static function forEntry(FormEntry $entry, bool $readOnly): self
    {
        $entries = app(FormEntryService::class);
        $mapper = new SurveyJsTemplateMapper;
        // System templates are shown in the request's locale (stored keys and answers unchanged).
        $fields = SystemTemplateText::draftFields($entry->template, $entries->draftFieldArrays($entry));
        $name = $entry->template !== null ? SystemTemplateText::name($entry->template, $entries->entryDisplayName($entry)) : $entries->entryDisplayName($entry);

        return new self(
            id: EncryptedId::encode((int) $entry->id),
            name: $name,
            filled: $entries->isComplete($entry),
            filledAt: $entry->filled_at?->toIso8601String(),
            filledAtLabel: $entry->filled_at?->format(DisplayDate::PADDED_TIME),
            assignedAt: $entry->assigned_at->toIso8601String(),
            assignedAtLabel: $entry->assigned_at->format(DisplayDate::PADDED),
            readOnly: $readOnly,
            schema: $mapper->fromDraftFields($fields, $name),
            answers: (object) $mapper->surveyDataFromFillAnswers($fields, $entries->decodedFillAnswers($entry)),
        );
    }
}
