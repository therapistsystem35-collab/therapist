<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Enums\TemplatePublicationStatus;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Presenters\TemplateResponsePresenter;
use App\Domains\Templates\Services\TemplateResponseService;
use App\Domains\Templates\Services\TemplateService;
use App\Domains\Users\Models\User;
use App\Http\Resources\Physio\Templates\TemplateResponsesResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
        private readonly TemplateResponsePresenter $presenter,
    ) {}

    public function overview(Request $request, string $template): JsonResponse
    {
        $therapistId = $this->therapistId($request);
        $record = $this->template($template, $therapistId);

        if (! $this->collecting($record)) {
            return TemplateResponsesResource::notCollecting()->response();
        }

        $id = (int) $record->id;

        return (new TemplateResponsesResource($this->presenter->overview(
            $this->responses->overview($id, $therapistId),
            $this->responses->firstSubmissionId($id, $therapistId),
        )))->response();
    }

    public function show(Request $request, string $template, string $entry): JsonResponse
    {
        $therapistId = $this->therapistId($request);
        $record = $this->template($template, $therapistId);
        abort_unless($this->collecting($record), 404);

        $id = (int) $record->id;
        $entryId = EncryptedId::decode($entry);
        $row = $this->responses->findSubmission($entryId, $id, $therapistId);
        abort_if($row === null, 404);

        return (new TemplateResponsesResource($this->presenter->submission(
            $row,
            $this->responses->submissionCursor($entryId, $id, $therapistId),
            $this->responses->submissionLines($row),
        )))->response();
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

    private function therapistId(Request $request): int
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPhysioTherapist(), 403);

        return (int) $user->id;
    }
}
