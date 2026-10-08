<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\DTO\AssignTemplateToCaseData;
use App\Domains\Templates\DTO\AssignTemplateToSessionData;
use App\Domains\Templates\Exceptions\FormEntryAnswerCannotBeSavedException;
use App\Domains\Templates\Exceptions\TemplateCannotBeAssignedException;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Services\TemplateService;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;
use Throwable;

/**
 * Assignment list + assign/unassign for case/session templates.
 * Fill-modal state lives in {@see ManagesTemplateFillModal}.
 */
trait ManagesAssignedTemplates
{
    public ?int $assignPickerTemplateId = null;

    /** @var list<int> */
    public array $assignPickerTemplateIds = [];

    #[Locked]
    public ?int $removeAssignedTemplateEntryId = null;

    public ?string $removeAssignedTemplateName = null;

    abstract protected function templateAssignmentContext(): string;

    abstract protected function templateAssignmentTargetId(): int;

    abstract protected function assignedTemplatesList(): Collection;

    public function getAssignedTemplatesProperty(): Collection
    {
        return $this->assignedTemplatesList()
            ->loadMissing(['template', 'answers.templateField']);
    }

    public function getAssignPickerTemplatesProperty(): array
    {
        $available = app(TemplateService::class)->getAvailableTemplates(
            $this->therapistUserId(),
            $this->templateAssignmentContext(),
        );

        return array_merge(
            $available['system']->all(),
            $available['custom']->all(),
        );
    }

    public function openAssignTemplateModal(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-assign-template-modal');

            return;
        }

        $this->assignPickerTemplateId = null;
        $this->assignPickerTemplateIds = collect($this->assignPickerTemplates)
            ->map(static fn ($template): int => (int) $template->id)
            ->values()
            ->all();

        $this->dispatch('open-assign-template-modal');
    }

    public function resetAssignTemplateModal(): void
    {
        $this->assignPickerTemplateId = null;
    }

    public function assignSelectedTemplate(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        if ($this->assignPickerTemplateId === null) {
            return;
        }

        $this->authorizeTemplateAssignmentTarget();

        $therapistUserId = $this->therapistUserId();
        $templateId = (int) $this->assignPickerTemplateId;

        try {
            if ($this->templateAssignmentContext() === 'case') {
                app(FormEntryService::class)->assignToCase(new AssignTemplateToCaseData(
                    templateId: $templateId,
                    injuryId: $this->templateAssignmentTargetId(),
                    therapistUserId: $therapistUserId,
                ));
            } else {
                app(FormEntryService::class)->assignToSession(new AssignTemplateToSessionData(
                    templateId: $templateId,
                    sessionId: $this->templateAssignmentTargetId(),
                    therapistUserId: $therapistUserId,
                ));
            }
        } catch (TemplateCannotBeAssignedException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        } catch (Throwable $throwable) {
            report($throwable);
            $message = trim($throwable->getMessage());
            $this->notifyError($message !== '' ? $message : 'Template could not be assigned.');

            return;
        }

        $this->assignPickerTemplateId = null;
        unset($this->assignedTemplates, $this->assignedTemplatesForAssessment);
        $this->dispatch('close-assign-template-modal');
        $this->dispatch('assign-template-succeeded', context: $this->templateAssignmentContext());
        $this->notifySuccess('Template assigned.');
    }

    public function confirmRemoveAssignedTemplate(int $entryId): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $entry = $this->resolveOwnedFormEntry($entryId);

        if ($entry === null) {
            return;
        }

        $this->removeAssignedTemplateEntryId = (int) $entry->id;
        $this->removeAssignedTemplateName = $this->entryDisplayName($entry);
        $this->dispatch(
            'open-remove-assigned-template-modal',
            context: $this->templateAssignmentContext(),
        );
    }

    public function resetRemoveAssignedTemplateModal(): void
    {
        $this->removeAssignedTemplateEntryId = null;
        $this->removeAssignedTemplateName = null;
    }

    public function removeAssignedTemplate(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        if ($this->removeAssignedTemplateEntryId === null) {
            return;
        }

        $this->authorizeTemplateAssignmentTarget();

        try {
            app(FormEntryService::class)->deleteResponse(
                $this->removeAssignedTemplateEntryId,
                $this->therapistUserId(),
            );
        } catch (FormEntryAnswerCannotBeSavedException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        }

        if (property_exists($this, 'fillingEntryId')
            && $this->fillingEntryId === $this->removeAssignedTemplateEntryId
            && method_exists($this, 'resetFillTemplateModal')
        ) {
            $this->resetFillTemplateModal();
        }

        $this->resetRemoveAssignedTemplateModal();
        $this->dispatch(
            'close-remove-assigned-template-modal',
            context: $this->templateAssignmentContext(),
        );
        $this->notifySuccess('Assignment removed.');
    }

    public function entryPreviewText(FormEntry $entry): string
    {
        return app(FormEntryService::class)->entryPreviewText($entry);
    }

    public function entryStatusLabel(FormEntry $entry): string
    {
        return app(FormEntryService::class)->entryStatusLabel($entry);
    }

    public function entryDisplayName(FormEntry $entry): string
    {
        return app(FormEntryService::class)->entryDisplayName($entry);
    }

    protected function resolveOwnedFormEntry(int $entryId): ?FormEntry
    {
        return app(FormEntryService::class)->findOwnedActiveAssignmentForContext(
            $entryId,
            $this->therapistUserId(),
            $this->templateAssignmentContext(),
            $this->templateAssignmentTargetId(),
        );
    }

    private function authorizeTemplateAssignmentTarget(): void
    {
        if ($this->templateAssignmentContext() === 'case') {
            $injury = Injury::query()->findOrFail($this->templateAssignmentTargetId());
            $this->authorize('update', $injury);

            return;
        }

        $session = WorkoutSession::query()->findOrFail($this->templateAssignmentTargetId());
        $this->authorize('update', $session);
    }
}
