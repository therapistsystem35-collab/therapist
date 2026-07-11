<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Injuries\Actions\CreateCaseAction;
use App\Domains\Injuries\Actions\UpdateCaseAction;
use App\Domains\Injuries\DTO\CreateCaseData;
use App\Domains\Injuries\DTO\UpdateCaseData;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Requests\StoreCaseRequest;
use App\Domains\Injuries\Requests\UpdateCaseRequest;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\BuildsPhysioPatientBreadcrumbs;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

class PatientCases extends Page
{
    use AuthorizesPhysioPatientAccess;
    use BuildsPhysioPatientBreadcrumbs;
    use DecryptsRouteIds;
    use NotifiesWithFilament;

    public string $encryptedPatientId = '';

    /**
     * #[Locked] — security identifier. Set ONLY in mount() after the
     * encrypted query-string id has been decoded and the
     * patient-ownership check has passed. Mutating methods read this
     * property to re-fetch the live Patient via the computed
     * property below; the model itself is never held on a public
     * property (which would allow the Livewire snapshot to be
     * tampered to swap to an unrelated patient).
     */
    #[Locked]
    public int $patientId = 0;

    /**
     * Shape mirrors PatientProfile::$caseForm so we can reuse
     * StoreCaseRequest::rules() verbatim instead of carrying a second
     * inline copy that would silently drift on every rule tweak.
     *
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
    private const PER_PAGE_OPTIONS = [10, 25, 50];

    protected static ?string $slug = 'patients/cases';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.patients.cases.index';

    protected static ?string $title = '';

    protected ?string $heading = '';

    protected ?string $subheading = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->isPhysioTherapist() ?? false;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $patientId = $this->decryptPatientId();
        $this->encryptedPatientId = $this->encryptedPatientIdFromRequest($patientId);
        $this->authorizePatientOwnership($patientId);

        $patient = app(IPatientService::class)
            ->findForTherapist($patientId, $this->therapistUserId());

        if (! $patient) {
            abort(404);
        }

        $this->patientId = (int) $patient->id;

        $this->authorize('view', $patient);
    }

    public function getPatientProperty(): ?Patient
    {
        if ($this->patientId <= 0) {
            return null;
        }

        return app(IPatientService::class)
            ->findForTherapist($this->patientId, $this->therapistUserId());
    }

    /**
     * @return list<array{label: string, url: string|null}>
     */
    public function getPageBreadcrumbItems(): array
    {
        $patient = $this->patient;
        if ($patient === null) {
            return [
                $this->patientsListBreadcrumbItem(),
                ['label' => 'Cases', 'url' => null],
            ];
        }

        return $this->patientCasesPageBreadcrumbItems($patient, $this->encryptedPatientId);
    }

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
        return self::PER_PAGE_OPTIONS;
    }

    public function updatedSearch(): void
    {
        $this->page = 1;
    }

    public function updatedPerPage(): void
    {
        if (! in_array($this->perPage, self::PER_PAGE_OPTIONS, true)) {
            $this->perPage = self::PER_PAGE_OPTIONS[0];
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
        $patient = $this->ensurePatient();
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
        $patient = $this->ensurePatient();
        $this->authorize('update', $patient);

        if (($this->caseForm['severity'] ?? null) === '') {
            $this->caseForm['severity'] = null;
        }

        $status = (string) ($this->caseForm['status'] ?? 'active');
        if ($status !== 'closed') {
            $this->caseForm['end_date'] = null;
        } elseif ($this->emptyToNullString($this->caseForm['end_date'] ?? null) === null) {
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

        $endDate = $this->emptyToNullString($this->caseForm['end_date'] ?? null);

        $data = new UpdateCaseData(
            title: trim((string) $this->caseForm['title']),
            diagnose: $this->emptyToNullString($this->caseForm['diagnose'] ?? null),
            injuryType: $this->emptyToNullString($this->caseForm['injury_type'] ?? null),
            bodyArea: $this->emptyToNullString($this->caseForm['body_area'] ?? null),
            severity: $this->emptyToNullString($this->caseForm['severity'] ?? null),
            cause: $this->emptyToNullString($this->caseForm['cause'] ?? null),
            injuryDate: $this->emptyToNullString($this->caseForm['injury_date'] ?? null),
            notes: $this->emptyToNullString($this->caseForm['notes'] ?? null),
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
        $patient = $this->ensurePatient();
        $this->authorize('update', $patient);

        if (($this->caseForm['severity'] ?? null) === '') {
            $this->caseForm['severity'] = null;
        }

        $this->validate(StoreCaseRequest::rules());

        app(CreateCaseAction::class)->execute(new CreateCaseData(
            patientUserId: (int) $patient->user_id,
            therapistUserId: (int) auth()->id(),
            title: trim((string) $this->caseForm['title']),
            diagnose: $this->emptyToNullString($this->caseForm['diagnose'] ?? null),
            injuryType: $this->emptyToNullString($this->caseForm['injury_type'] ?? null),
            bodyArea: $this->emptyToNullString($this->caseForm['body_area'] ?? null),
            severity: $this->emptyToNullString($this->caseForm['severity'] ?? null),
            cause: $this->emptyToNullString($this->caseForm['cause'] ?? null),
            injuryDate: $this->emptyToNullString($this->caseForm['injury_date'] ?? null),
            notes: $this->emptyToNullString($this->caseForm['notes'] ?? null),
            status: 'active',
        ));

        $this->resetCreateCaseForm();
        $this->dispatch('close-create-case-modal');

        Notification::make()
            ->title('Case created')
            ->success()
            ->send();
    }

    private function emptyToNullString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function ensurePatient(): Patient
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
