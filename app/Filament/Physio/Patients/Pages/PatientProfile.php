<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Domains\Injuries\Actions\CreateCaseAction;
use App\Domains\Injuries\DTO\CreateCaseData;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Requests\StoreCaseRequest;
use App\Domains\Patients\Actions\UpdatePatientProfileDetailsAction;
use App\Domains\Patients\DTO\UpdatePatientProfileDetailsData;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Requests\UpdatePhysioPatientProfileRequest;
use App\Filament\Physio\Pages\PatientsList;
use App\Filament\Physio\Patients\Support\PatientFolderStore;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;

class PatientProfile extends Page
{
    public ?int $patientId = null;

    public array $folders = [];

    /**
     * @var array<string, mixed>
     */
    public array $profileForm = [];

    /**
     * @var array<string, string|null>
     */
    public array $caseForm = [
        'title' => '',
        'body_area' => '',
        'injury_type' => '',
        'severity' => '',
        'cause' => '',
        'injury_date' => '',
        'diagnose' => '',
        'notes' => '',
    ];

    public bool $editingPatientInfo = false;

    public bool $editingReferral = false;

    public bool $editingNote = false;

    public bool $showCreateCaseModal = false;

    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'patients/profile';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.profile';

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $id = (int) request()->query('patient_id', 0);
        if ($id <= 0) {
            abort(404);
        }

        $this->patientId = $id;

        $patient = app(IPatientService::class)->findForTherapist($id, (int) auth()->id());

        if ($patient === null) {
            abort(404);
        }

        $this->authorize('view', $patient);

        $this->folders = PatientFolderStore::all($this->patientId);

        $this->fillProfileFormFromPatient($patient);
    }

    private function fillProfileFormFromPatient(Patient $patient): void
    {
        $presets = ['L', 'Syr', 'Pal'];
        $nat = $patient->nationality;
        if ($nat === null || $nat === '') {
            $nationality = '';
            $nationalityOther = '';
        } elseif (in_array($nat, $presets, true)) {
            $nationality = $nat;
            $nationalityOther = '';
        } else {
            $nationality = 'Other';
            $nationalityOther = $nat;
        }

        $this->profileForm = [
            'first_name' => $patient->first_name,
            'middle_name' => $patient->middle_name ?? '',
            'last_name' => $patient->last_name,
            'file_no' => $patient->file_no,
            'physio_code' => $patient->physio_code ?? '',
            'dob' => $patient->dob?->format('Y-m-d') ?? '',
            'gender' => $patient->gender ?? '',
            'phone' => $patient->phone ?? '',
            'family_tel' => $patient->family_tel ?? '',
            'mother_name' => $patient->mother_name ?? '',
            'father_name' => $patient->father_name ?? '',
            'nationality' => $nationality,
            'nationality_other' => $nationalityOther,
            'address' => $patient->address ?? '',
            'profession' => $patient->profession ?? '',
            'educational_level' => $patient->educational_level ?? '',
            'marital_status' => $patient->marital_status ?? '',
            'nb_children' => $patient->nb_children !== null ? (string) $patient->nb_children : '',
            'reffered_by' => $patient->reffered_by ?? '',
            'referred_date' => $patient->referred_date?->format('Y-m-d') ?? '',
            'diagnosis' => $patient->diagnosis ?? '',
            'first_visit_date' => $patient->first_visit_date?->format('Y-m-d') ?? '',
            'note' => $patient->note ?? '',
            'email' => $patient->email ?? '',
        ];
    }

    public function getPatientProperty(): ?Patient
    {
        if ($this->patientId === null || $this->patientId <= 0) {
            return null;
        }

        $patient = app(IPatientService::class)->findForTherapist($this->patientId, (int) auth()->id());
        if ($patient !== null) {
            $patient->loadMissing([
                'medicationHistory' => static function ($query): void {
                    $query->orderByDesc('start_date')->orderByDesc('id');
                },
            ]);
        }

        return $patient;
    }

    public function getCasesProperty(): Collection
    {
        $patient = $this->patient;

        if ($patient === null) {
            return new Collection();
        }

        $cases = app(IInjuryService::class)->listForPatient((int) $patient->user_id, (int) auth()->id());

        return $cases
            ->sort(function (Injury $a, Injury $b): int {
                $orderA = $a->status === 'active' ? 0 : 1;
                $orderB = $b->status === 'active' ? 0 : 1;
                if ($orderA !== $orderB) {
                    return $orderA <=> $orderB;
                }

                return ((int) $b->id) <=> ((int) $a->id);
            })
            ->values();
    }

    public function openCreateCaseModal(): void
    {
        $this->resetCaseForm();
        $this->resetErrorBag(array_keys(StoreCaseRequest::rules()));
        $this->showCreateCaseModal = true;
    }

    public function closeCreateCaseModal(): void
    {
        $this->showCreateCaseModal = false;
        $this->resetCaseForm();
        $this->resetErrorBag(array_keys(StoreCaseRequest::rules()));
    }

    public function createCase(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('update', $patient);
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
        ));

        $this->closeCreateCaseModal();

        Notification::make()
            ->title('Case created')
            ->success()
            ->send();
    }

    public function openPatientInfoSection(): void
    {
        $this->editingPatientInfo = true;
        $this->js('document.getElementById("section-patient-info")?.scrollIntoView({behavior:"smooth", block:"start"})');
    }

    public function editPatientInfo(): void
    {
        $this->editingPatientInfo = true;
    }

    public function cancelPatientInfo(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            return;
        }

        $this->fillPatientInfoFromPatient($patient);
        $this->editingPatientInfo = false;
        $this->resetErrorBag(array_keys(UpdatePhysioPatientProfileRequest::patientInfoRules($patient->id)));
    }

    public function savePatientInfo(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('update', $patient);

        $this->normalizeNbChildrenForForm();
        $this->normalizeOptionalInternationalPhone('family_tel');
        $this->normalizeNationalityPresetForForm();

        $this->validate(
            UpdatePhysioPatientProfileRequest::patientInfoRules($patient->id),
            UpdatePhysioPatientProfileRequest::messages(),
        );

        $this->persistProfileDetails($patient);
        $this->editingPatientInfo = false;

        Notification::make()
            ->title('Saved')
            ->success()
            ->duration(2500)
            ->send();
    }

    public function editReferral(): void
    {
        $this->editingReferral = true;
    }

    public function cancelReferral(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            return;
        }

        $this->fillReferralFromPatient($patient);
        $this->editingReferral = false;
        $this->resetErrorBag(array_keys(UpdatePhysioPatientProfileRequest::referralRules()));
    }

    public function saveReferral(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('update', $patient);

        $this->validate(
            UpdatePhysioPatientProfileRequest::referralRules(),
            UpdatePhysioPatientProfileRequest::messages(),
        );

        $this->persistProfileDetails($patient);
        $this->editingReferral = false;

        Notification::make()
            ->title('Saved')
            ->success()
            ->duration(2500)
            ->send();
    }

    public function editNote(): void
    {
        $this->editingNote = true;
    }

    public function cancelNote(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            return;
        }

        $this->profileForm['note'] = $patient->note ?? '';
        $this->editingNote = false;
        $this->resetErrorBag(array_keys(UpdatePhysioPatientProfileRequest::noteRules()));
    }

    public function saveNote(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('update', $patient);

        $this->validate(
            UpdatePhysioPatientProfileRequest::noteRules(),
            UpdatePhysioPatientProfileRequest::messages(),
        );

        $this->persistProfileDetails($patient);
        $this->editingNote = false;

        Notification::make()
            ->title('Saved')
            ->success()
            ->duration(2500)
            ->send();
    }

    private function persistProfileDetails(Patient $patient): void
    {
        $dto = $this->buildProfileDetailsDto();
        $updated = app(UpdatePatientProfileDetailsAction::class)->execute($patient, $dto);
        $this->fillProfileFormFromPatient($updated);
    }

    private function buildProfileDetailsDto(): UpdatePatientProfileDetailsData
    {
        $f = $this->profileForm;

        return new UpdatePatientProfileDetailsData(
            firstName: trim((string) ($f['first_name'] ?? '')),
            middleName: $this->emptyToNullString($f['middle_name'] ?? null),
            lastName: trim((string) ($f['last_name'] ?? '')),
            fileNo: trim((string) ($f['file_no'] ?? '')),
            physioCode: $this->emptyToNullString($f['physio_code'] ?? null),
            dob: trim((string) ($f['dob'] ?? '')),
            gender: trim((string) ($f['gender'] ?? '')),
            phone: trim((string) ($f['phone'] ?? '')),
            email: $this->emptyToNullString($f['email'] ?? null),
            motherName: $this->emptyToNullString($f['mother_name'] ?? null),
            nationality: $this->resolvedNationalityForDto($f),
            address: $this->emptyToNullString($f['address'] ?? null),
            profession: $this->emptyToNullString($f['profession'] ?? null),
            educationalLevel: $this->emptyToNullString($f['educational_level'] ?? null),
            maritalStatus: $this->emptyToNullString($f['marital_status'] ?? null),
            nbChildren: $this->normalizedNbChildren(),
            refferedBy: $this->emptyToNullString($f['reffered_by'] ?? null),
            firstVisitDate: $this->emptyToNullString($f['first_visit_date'] ?? null),
            note: $this->emptyToNullString($f['note'] ?? null),
            familyTel: $this->emptyToNullString($f['family_tel'] ?? null),
            fatherName: $this->emptyToNullString($f['father_name'] ?? null),
            diagnosis: $this->emptyToNullString($f['diagnosis'] ?? null),
            referredDate: $this->emptyToNullString($f['referred_date'] ?? null),
        );
    }

    /**
     * @param  array<string, mixed>  $f
     */
    private function resolvedNationalityForDto(array $f): ?string
    {
        $preset = trim((string) ($f['nationality'] ?? ''));
        if ($preset === '') {
            return null;
        }

        if ($preset === 'Other') {
            return $this->emptyToNullString($f['nationality_other'] ?? null);
        }

        return $preset;
    }

    private function normalizedNbChildren(): ?int
    {
        $raw = $this->profileForm['nb_children'] ?? null;
        if ($raw === null || (is_string($raw) && trim($raw) === '')) {
            return null;
        }

        return (int) $raw;
    }

    private function normalizeNbChildrenForForm(): void
    {
        if (trim((string) ($this->profileForm['nb_children'] ?? '')) === '') {
            $this->profileForm['nb_children'] = '';
        } else {
            $this->profileForm['nb_children'] = (string) (int) $this->profileForm['nb_children'];
        }
    }

    private function normalizeOptionalInternationalPhone(string $key): void
    {
        $raw = $this->profileForm[$key] ?? null;
        $trimmed = trim((string) $raw);
        $this->profileForm[$key] = $trimmed === '' ? null : $trimmed;
    }

    private function normalizeNationalityPresetForForm(): void
    {
        $v = $this->profileForm['nationality'] ?? null;
        if ($v === '') {
            $this->profileForm['nationality'] = null;
        }
    }

    private function fillPatientInfoFromPatient(Patient $patient): void
    {
        $this->fillProfileFormFromPatient($patient);
    }

    private function fillReferralFromPatient(Patient $patient): void
    {
        $this->profileForm['reffered_by'] = $patient->reffered_by ?? '';
        $this->profileForm['referred_date'] = $patient->referred_date?->format('Y-m-d') ?? '';
        $this->profileForm['diagnosis'] = $patient->diagnosis ?? '';
    }

    public function getTitle(): string
    {
        return $this->patient?->fullName() ?? 'Patient';
    }

    private function emptyToNullString(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function resetCaseForm(): void
    {
        $this->caseForm = [
            'title' => '',
            'body_area' => '',
            'injury_type' => '',
            'severity' => '',
            'cause' => '',
            'injury_date' => '',
            'diagnose' => '',
            'notes' => '',
        ];
    }

    public function getBreadcrumbs(): array
    {
        $patient = $this->patient;

        return [
            route(PatientsList::getRouteName()) => 'Patients',
            null => $patient?->fullName() ?? 'Patient',
        ];
    }
}
