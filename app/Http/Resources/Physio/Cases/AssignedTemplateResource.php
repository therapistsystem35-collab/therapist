<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Cases;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Support\SurveyJsTemplateMapper;
use App\Domains\Templates\Support\SystemTemplateText;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One template assigned to a case or session, with what the SPA needs to render it with SurveyJS:
 * the schema and the saved `answers` keyed by question name (`field_{id}`).
 *
 * @mixin FormEntry
 */
final class AssignedTemplateResource extends JsonResource
{
    public function __construct(FormEntry $entry, private readonly bool $readOnly)
    {
        parent::__construct($entry);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var FormEntry $entry */
        $entry = $this->resource;
        $entries = app(FormEntryService::class);
        $mapper = new SurveyJsTemplateMapper;
        // System templates are shown in the request's locale (stored keys and answers unchanged).
        $fields = SystemTemplateText::draftFields($entry->template, $entries->draftFieldArrays($entry));
        $name = $entry->template !== null ? SystemTemplateText::name($entry->template, $entries->entryDisplayName($entry)) : $entries->entryDisplayName($entry);

        return [
            'id' => EncryptedId::encode((int) $entry->id),
            'name' => $name,
            'filled' => $entries->isComplete($entry),
            'filled_at' => $entry->filled_at?->toIso8601String(),
            'filled_at_label' => $entry->filled_at?->format(DisplayDate::PADDED_TIME),
            'assigned_at' => $entry->assigned_at?->toIso8601String(),
            'assigned_at_label' => $entry->assigned_at?->format(DisplayDate::PADDED),
            'read_only' => $this->readOnly,
            'schema' => $mapper->fromDraftFields($fields, $name),
            'answers' => (object) $mapper->surveyDataFromFillAnswers($fields, $entries->decodedFillAnswers($entry)),
        ];
    }
}
