<?php

declare(strict_types=1);

namespace App\Filament\Physio\Templates\Concerns;

use App\Domains\Templates\DTO\TemplateQuestionSummaryData;
use App\Domains\Templates\DTO\TemplateResponseOverviewData;
use App\Domains\Templates\DTO\TemplateSubmissionCursorData;
use App\Domains\Templates\Enums\TemplatePublicationStatus;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Services\TemplateResponseService;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Locked;

/**
 * Responses tab for {@see \App\Filament\Physio\Templates\EditTemplate}.
 *
 * The page validates and reads. Aggregation lives in {@see TemplateResponseService}.
 */
trait ManagesTemplateResponses
{
    public string $builderTab = 'questions';

    public string $responseView = 'submissions';

    public string $responseSearch = '';

    public int $responsePage = 1;

    public bool $responseDetailOpen = false;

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

    public function setResponseView(string $view): void
    {
        if (! $this->responsesCollecting()) {
            return;
        }

        if (! in_array($view, ['overview', 'questions', 'submissions'], true)) {
            return;
        }

        $this->responseView = $view;
    }

    public function updatedResponseSearch(): void
    {
        $clean = mb_substr(trim($this->responseSearch), 0, 80);

        if ($clean !== $this->responseSearch) {
            $this->responseSearch = $clean;
        }

        $this->responsePage = 1;
        $this->responseEntryId = null;
        $this->responseDetailOpen = false;
    }

    public function gotoResponsePage(int $page): void
    {
        $this->responsePage = max(1, $page);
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

        if ($entry === null) {
            $this->responseEntryId = $entryId;
            $this->responseDetailOpen = true;
            $this->responseView = 'submissions';

            return;
        }

        $this->builderTab = 'responses';
        $this->responseView = 'submissions';
        $this->responseEntryId = $entryId;
        $this->responseDetailOpen = true;
    }

    public function showResponseList(): void
    {
        $this->responseDetailOpen = false;
    }

    public function openAdjacentResponse(string $direction): void
    {
        if ($this->responseEntryId === null || $this->templateId === null) {
            return;
        }

        $cursor = $this->responseCursor();

        if ($cursor === null) {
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
        if ($fieldId <= 0) {
            return;
        }

        $this->responseQuestionId = $fieldId;
        $this->responseQuestionPage = 1;
        $this->responseView = 'questions';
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
     * @return LengthAwarePaginator<int, FormEntry>
     */
    public function responseSubmissions(): LengthAwarePaginator
    {
        if (! $this->responsesCollecting() || $this->templateId === null) {
            return new LengthAwarePaginator([], 0, TemplateResponseService::SUBMISSION_PAGE_SIZE);
        }

        return $this->templateResponseService->submissions(
            (int) $this->templateId,
            (int) auth()->id(),
            $this->responseSearch,
            $this->responsePage,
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
            $this->responseSearch,
        );
    }

    /**
     * @return list<array{kind: string, label: string, value: string, deactivated: bool}>
     */
    public function responseLines(FormEntry $entry): array
    {
        return $this->templateResponseService->submissionLines($entry);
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
        if (! $this->responsesCollecting() || $this->templateId === null) {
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

    public function responseIsFilled(FormEntry $entry): bool
    {
        return $entry->filled_at !== null;
    }

    public function responseFilledChip(FormEntry $entry): string
    {
        return $this->responseIsFilled($entry) ? 'Filled' : 'Not filled';
    }

    public function responseFilledDate(FormEntry $entry): string
    {
        return $entry->filled_at?->format('M j, Y g:i A') ?? '—';
    }
}
