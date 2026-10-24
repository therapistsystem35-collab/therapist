<?php

declare(strict_types=1);

namespace App\Filament\Physio\Templates\Concerns;

use App\Domains\Templates\DTO\TemplateQuestionSummaryData;
use App\Domains\Templates\DTO\TemplateResponseOverviewData;
use App\Domains\Templates\DTO\TemplateSubmissionCursorData;
use App\Domains\Templates\Enums\TemplatePublicationStatus;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Services\TemplateResponseService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/**
 * Responses tab for {@see \App\Filament\Physio\Templates\EditTemplate}.
 *
 * One pane: Overview by default, whom + arrows for submissions, question filter for the body.
 * The page validates and reads. Aggregation lives in {@see TemplateResponseService}.
 */
trait ManagesTemplateResponses
{
    public string $builderTab = 'questions';

    public int $responseQuestionPage = 1;

    #[Locked]
    public ?int $responseEntryId = null;

    #[Locked]
    public ?int $responseQuestionId = null;

    protected TemplateResponseService $templateResponseService;

    public function responsesTabEnabled(): bool
    {
        return $this->templateId !== null;
    }

    public function responsesCollecting(): bool
    {
        return $this->responsesTabEnabled()
            && $this->templateStatus === TemplatePublicationStatus::Published->value;
    }

    public function setBuilderTab(string $tab): void
    {
        if (! in_array($tab, ['questions', 'responses'], true)) {
            return;
        }

        if ($tab === 'responses' && ! $this->responsesTabEnabled()) {
            return;
        }

        $this->builderTab = $tab;
    }

    public function selectResponseSubject(string|int|null $entryId): void
    {
        $id = is_numeric($entryId) ? (int) $entryId : 0;

        if ($id <= 0) {
            $this->showOverview();

            return;
        }

        $this->openResponse($id);
    }

    public function showOverview(): void
    {
        $this->responseEntryId = null;
    }

    public function openResponse(int $entryId): void
    {
        if (! $this->responsesCollecting() || $this->templateId === null || $entryId <= 0) {
            return;
        }

        $entry = $this->templateResponseService->findSubmission(
            $entryId,
            (int) $this->templateId,
            (int) auth()->id(),
        );

        $this->builderTab = 'responses';
        $this->responseEntryId = $entryId;

        if ($entry === null) {
            return;
        }
    }

    public function openAdjacentResponse(string $direction): void
    {
        if (! $this->responsesCollecting() || $this->templateId === null) {
            return;
        }

        if ($this->responseEntryId === null) {
            if ($direction !== 'next') {
                return;
            }

            $firstId = $this->templateResponseService->firstSubmissionId(
                (int) $this->templateId,
                (int) auth()->id(),
            );

            if ($firstId !== null) {
                $this->openResponse($firstId);
            }

            return;
        }

        $cursor = $this->responseCursor();

        if ($cursor === null) {
            return;
        }

        if ($direction === 'previous' && $cursor->previousId === null) {
            $this->showOverview();

            return;
        }

        $nextId = $direction === 'previous' ? $cursor->previousId : $cursor->nextId;

        if ($nextId === null) {
            return;
        }

        $this->openResponse($nextId);
    }

    public function setResponseQuestion(int $fieldId): void
    {
        $this->responseQuestionId = $fieldId > 0 ? $fieldId : null;
        $this->responseQuestionPage = 1;
    }

    public function setResponseQuestionFilter(string|int|null $fieldId): void
    {
        $id = is_numeric($fieldId) ? (int) $fieldId : 0;
        $this->setResponseQuestion($id);
    }

    public function gotoQuestionPage(int $page): void
    {
        $this->responseQuestionPage = max(1, $page);
    }

    /**
     * @return array{total: int, filled: int}
     */
    public function responseCounts(): array
    {
        if (! $this->responsesCollecting() || $this->templateId === null) {
            return ['total' => 0, 'filled' => 0];
        }

        return $this->templateResponseService->counts((int) $this->templateId, (int) auth()->id());
    }

    /**
     * @return Collection<int, FormEntry>
     */
    public function responseSubmissionChoices(): Collection
    {
        if (! $this->responsesCollecting() || $this->templateId === null) {
            return collect();
        }

        return $this->templateResponseService->submissionsForPicker(
            (int) $this->templateId,
            (int) auth()->id(),
        );
    }

    public function selectedSubmission(): ?FormEntry
    {
        if (! $this->responsesCollecting() || $this->responseEntryId === null || $this->templateId === null) {
            return null;
        }

        return $this->templateResponseService->findSubmission(
            (int) $this->responseEntryId,
            (int) $this->templateId,
            (int) auth()->id(),
        );
    }

    public function responseCursor(): ?TemplateSubmissionCursorData
    {
        if (! $this->responsesCollecting() || $this->responseEntryId === null || $this->templateId === null) {
            return null;
        }

        return $this->templateResponseService->submissionCursor(
            (int) $this->responseEntryId,
            (int) $this->templateId,
            (int) auth()->id(),
        );
    }

    /**
     * @return list<array{kind: string, label: string, value: string, deactivated: bool, fieldId: int|null}>
     */
    public function responseLines(FormEntry $entry): array
    {
        return $this->templateResponseService->submissionLines($entry, $this->responseQuestionId);
    }

    public function responseOverview(): TemplateResponseOverviewData
    {
        if (! $this->responsesCollecting() || $this->templateId === null) {
            return new TemplateResponseOverviewData(0, 0, []);
        }

        return $this->templateResponseService->overview((int) $this->templateId, (int) auth()->id());
    }

    /**
     * @return list<array{id: int, label: string}>
     */
    public function responseQuestionChoices(): array
    {
        if (! $this->responsesCollecting() || $this->templateId === null) {
            return [];
        }

        return $this->templateResponseService->questionChoices((int) $this->templateId, (int) auth()->id());
    }

    public function responseQuestionSummary(): ?TemplateQuestionSummaryData
    {
        if (! $this->responsesCollecting() || $this->templateId === null || $this->responseQuestionId === null) {
            return null;
        }

        return $this->templateResponseService->question(
            (int) $this->templateId,
            (int) auth()->id(),
            $this->responseQuestionId,
            $this->responseQuestionPage,
        );
    }

    public function responsePatientLabel(FormEntry $entry): string
    {
        $name = trim((string) ($entry->patient?->fullName() ?? ''));

        return $name !== '' ? $name : 'Unknown patient';
    }

    public function responseContextLabel(FormEntry $entry): string
    {
        if ($entry->session_id !== null) {
            $date = $entry->session?->session_date?->format('M j, Y');

            return $date !== null && $date !== '' ? 'Session '.$date : 'Session';
        }

        $title = trim((string) ($entry->injury?->title ?? ''));

        return $title !== '' ? $title : 'Assignment';
    }

    public function responseWhenLabel(FormEntry $entry): string
    {
        $moment = $entry->filled_at ?? $entry->assigned_at;

        return $moment?->diffForHumans() ?? '—';
    }

    public function responseSubjectOptionLabel(FormEntry $entry): string
    {
        return $this->responsePatientLabel($entry)
            .' · '.$this->responseContextLabel($entry)
            .' · '.$this->responseWhenLabel($entry);
    }

    public function responseIsFilled(FormEntry $entry): bool
    {
        return $entry->filled_at !== null;
    }

    public function responseFilledDate(FormEntry $entry): string
    {
        return $entry->filled_at?->format('M j, Y g:i A') ?? '—';
    }
}
