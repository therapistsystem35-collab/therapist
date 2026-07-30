<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Injuries\Actions\CreateCaseAction;
use App\Domains\Injuries\Actions\UpdateCaseAction;
use App\Domains\Injuries\DTO\CreateCaseData;
use App\Domains\Injuries\DTO\UpdateCaseData;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Requests\StoreCaseRequest;
use App\Domains\Injuries\Requests\UpdateCaseRequest;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\Patients\Models\Patient;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/**
 * Cases list + create/edit modals for PatientProfile.
 *
 * Host page must expose a computed `patient` property and use NotifiesWithFilament
 * (for notifyError on closed-case guard).
 *
 * @property-read Patient|null $patient
 */
trait ManagesPatientCasesList
{
    /**
     * @var array{
     *     title: string,
     *     body_area: string,
     *     severity: ?string,
     *     injury_type: ?string,
     *     cause: ?string,
     *     injury_date: ?string,
     *     diagnose: ?string,
     *     notes: ?string,
     *     status: string,
     *     end_date: ?string,
     * }
     */
    public array $caseForm = [
        'title' => '',
        'body_area' => '',
        'severity' => null,
        'injury_type' => null,
        'cause' => null,
        'injury_date' => null,
        'diagnose' => null,
        'notes' => null,
        'status' => 'active',
        'end_date' => null,
    ];

    #[Locked]
    public ?int $editingCaseId = null;

    public string $search = '';

    public int $page = 1;

    public int $perPage = 10;

    /** @var list<int> */
    private const CASES_PER_PAGE_OPTIONS = [10, 25, 50];

    public function getCasesProperty(): Collection
    {
        $patient = $this->patient;
        if ($patient === null) {
            return new Collection;
        }

        return app(IInjuryService::class)
            ->listForPatient((int) $patient->user_id, (int) auth()->id())
            ->sortBy(function ($case) {
                return match ($case->status) {
                    'active' => 0,
                    'on_hold' => 1,
                    'closed' => 2,
                    default => 3,
                };
            })
            ->values();
    }

    public function getFilteredCasesProperty(): Collection
    {
        $term = mb_strtolower(trim($this->search));

        if ($term === '') {
            return $this->cases;
        }

        return $this->cases
            ->filter(function (Injury $case) use ($term): bool {
                $title = mb_strtolower(trim((string) ($case->title ?? '')));

                return str_contains($title, $term);
            })
            ->values();
    }

    public function getCasesTotalProperty(): int
    {
        return $this->filteredCases->count();
    }

    public function getCasesLastPageProperty(): int
    {
        return max(1, (int) ceil($this->casesTotal / max(1, $this->perPage)));
    }

    public function getEffectivePageProperty(): int
    {
        return max(1, min($this->page, $this->casesLastPage));
    }

    public function getPaginatedCasesProperty(): Collection
    {
        $offset = ($this->effectivePage - 1) * $this->perPage;

        return $this->filteredCases
            ->slice($offset, $this->perPage)
            ->values();
    }

    /**
     * @return list<int>
     */
    public function getPerPageOptionsProperty(): array
    {
        return self::CASES_PER_PAGE_OPTIONS;
    }

    public function updatedSearch(): void
    {
        $this->page = 1;
    }

    public function updatedPerPage(): void
    {
        if (! in_array($this->perPage, self::CASES_PER_PAGE_OPTIONS, true)) {
            $this->perPage = self::CASES_PER_PAGE_OPTIONS[0];
        }

        $this->page = 1;
    }

    public function gotoPage(int $page): void
    {
        $this->page = max(1, min($page, $this->casesLastPage));
    }

    public function resetCreateCaseForm(): void
    {
        $this->resetCaseForm();
        $this->resetErrorBag(array_keys(StoreCaseRequest::rules()));
    }

    public function resetCaseForm(): void
    {
        $this->caseForm = [
            'title' => '',
            'body_area' => '',
            'severity' => null,
            'injury_type' => null,
            'cause' => null,
            'injury_date' => null,
            'diagnose' => null,
            'notes' => null,
            'status' => 'active',
            'end_date' => null,
        ];
        $this->resetValidation();
    }

    public function resetEditCaseForm(): void
    {
        $this->editingCaseId = null;
        $this->resetCaseForm();
        $this->resetErrorBag(array_keys(UpdateCaseRequest::rules()));
    }

    public function openEditCase(int $caseId): void
    {
        $patient = $this->ensureCasesListPatient();
        $this->authorize('update', $patient);

        $case = $this->findOwnedCase($caseId, $patient);
        if (! $case instanceof Injury) {
            abort(404);
        }

        if (CaseMutationGuard::isClosed($case)) {
            $this->notifyError('This case is closed. Reopen the case to make changes.');

            return;
        }

        $this->editingCaseId = $caseId;
        $this->caseForm = [
            'title' => $case->title ?? '',
            'body_area' => $case->body_area ?? '',
            'severity' => $case->severity,
            'injury_type' => $case->injury_type,
            'cause' => $case->cause,
            'injury_date' => $case->injury_date?->format('Y-m-d'),
            'diagnose' => $case->diagnose,
            'notes' => $case->notes,
            'status' => $case->status ?? 'active',
            'end_date' => $case->end_date?->format('Y-m-d'),
        ];
        $this->resetErrorBag(array_keys(UpdateCaseRequest::rules()));
    }

    public function updateCase(): void
    {
        $patient = $this->ensureCasesListPatient();
        $this->authorize('update', $patient);

        if (($this->caseForm['severity'] ?? null) === '') {
            $this->caseForm['severity'] = null;
        }

        $status = (string) ($this->caseForm['status'] ?? 'active');
        if ($status !== 'closed') {
            $this->caseForm['end_date'] = null;
        } elseif ($this->emptyCaseFormValue($this->caseForm['end_date'] ?? null) === null) {
            $this->caseForm['end_date'] = now()->format('Y-m-d');
        }

        $this->validate(UpdateCaseRequest::rules());

        $case = $this->findOwnedCase((int) $this->editingCaseId, $patient);
        if (! $case instanceof Injury) {
            abort(404);
        }

        if (CaseMutationGuard::isClosed($case)) {
            $this->notifyError('This case is closed. Reopen the case to make changes.');

            return;
        }

        $endDate = $this->emptyCaseFormValue($this->caseForm['end_date'] ?? null);

        $data = new UpdateCaseData(
            title: trim((string) $this->caseForm['title']),
            diagnose: $this->emptyCaseFormValue($this->caseForm['diagnose'] ?? null),
            injuryType: $this->emptyCaseFormValue($this->caseForm['injury_type'] ?? null),
            bodyArea: $this->emptyCaseFormValue($this->caseForm['body_area'] ?? null),
            severity: $this->emptyCaseFormValue($this->caseForm['severity'] ?? null),
            cause: $this->emptyCaseFormValue($this->caseForm['cause'] ?? null),
            injuryDate: $this->emptyCaseFormValue($this->caseForm['injury_date'] ?? null),
            notes: $this->emptyCaseFormValue($this->caseForm['notes'] ?? null),
            status: $status,
            endDate: $endDate,
        );

        app(UpdateCaseAction::class)->execute($case, $data);

        $this->editingCaseId = null;
        $this->resetCaseForm();
        $this->dispatch('close-edit-case-modal');

        Notification::make()
            ->title('Case updated')
            ->success()
            ->send();
    }

    public function createCase(): void
    {
        $patient = $this->ensureCasesListPatient();
        $this->authorize('update', $patient);

        if (($this->caseForm['severity'] ?? null) === '') {
            $this->caseForm['severity'] = null;
        }

        $this->validate(StoreCaseRequest::rules());

        app(CreateCaseAction::class)->execute(new CreateCaseData(
            patientUserId: (int) $patient->user_id,
            therapistUserId: (int) auth()->id(),
            title: trim((string) $this->caseForm['title']),
            diagnose: $this->emptyCaseFormValue($this->caseForm['diagnose'] ?? null),
            injuryType: $this->emptyCaseFormValue($this->caseForm['injury_type'] ?? null),
            bodyArea: $this->emptyCaseFormValue($this->caseForm['body_area'] ?? null),
            severity: $this->emptyCaseFormValue($this->caseForm['severity'] ?? null),
            cause: $this->emptyCaseFormValue($this->caseForm['cause'] ?? null),
            injuryDate: $this->emptyCaseFormValue($this->caseForm['injury_date'] ?? null),
            notes: $this->emptyCaseFormValue($this->caseForm['notes'] ?? null),
            status: 'active',
        ));

        $this->resetCreateCaseForm();
        $this->dispatch('close-create-case-modal');

        Notification::make()
            ->title('Case created')
            ->success()
            ->send();
    }

    private function emptyCaseFormValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function ensureCasesListPatient(): Patient
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        return $patient;
    }

    private function findOwnedCase(int $caseId, Patient $patient): ?Injury
    {
        return app(IInjuryService::class)
            ->findForPatient($caseId, (int) $patient->user_id);
    }
}
