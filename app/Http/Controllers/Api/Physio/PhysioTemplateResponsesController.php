<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Enums\TemplatePublicationStatus;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Services\TemplateResponseService;
use App\Domains\Templates\Services\TemplateService;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Data\Physio\Templates\TemplateResponsesData;
use App\Http\Data\Physio\Templates\TemplateSubmissionData;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Responses tab of the template editor: one overview by question, then one submission at a time.
 * Aggregation lives in TemplateResponseService; every read is limited to this therapist's entries.
 */
final class PhysioTemplateResponsesController
{
    public function __construct(
        private readonly TemplateService $templates,
        private readonly TemplateResponseService $responses,
    ) {}

    public function overview(string $template): JsonResponse
    {
        $therapistId = (int) PhysioRecords::therapist()->id;
        $record = $this->template($template, $therapistId);

        if (! $this->collecting($record)) {
            return new JsonResponse(['data' => TemplateResponsesData::notCollecting()]);
        }

        $id = (int) $record->id;

        return new JsonResponse(['data' => TemplateResponsesData::forOverview(
            $this->responses->overview($id, $therapistId),
            $this->responses->firstSubmissionId($id, $therapistId),
        )]);
    }

    public function show(string $template, string $entry): JsonResponse
    {
        $therapistId = (int) PhysioRecords::therapist()->id;
        $record = $this->template($template, $therapistId);
        abort_unless($this->collecting($record), 404);

        $id = (int) $record->id;
        $entryId = EncryptedId::decode($entry);
        $row = $this->responses->findSubmission($entryId, $id, $therapistId);
        abort_if($row === null, 404);

        return new JsonResponse(['data' => TemplateSubmissionData::forEntry(
            $row,
            $this->responses->submissionCursor($entryId, $id, $therapistId),
            $this->responses->submissionLines($row),
        )]);
    }

    private function collecting(Template $template): bool
    {
        return $template->status === TemplatePublicationStatus::Published;
    }

    private function template(string $encrypted, int $therapistId): Template
    {
        $record = $this->templates->findVisibleToTherapist(EncryptedId::decode($encrypted), $therapistId);
        abort_if($record === null, 404);
        Gate::authorize('view', $record);

        return $record;
    }
}
