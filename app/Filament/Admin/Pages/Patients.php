<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Actions\Admin\AdminCreatePatientAction;
use App\Domains\Patients\DTO\AdminCreatePatientData;
use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\Interface\Services\IAdminPatientService;
use App\Domains\Patients\Interface\Services\IPatientSearchService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;
use UnitEnum;

class Patients extends Page
{
    use WithPagination;

    public const PER_PAGE = 20;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-heart';

    protected static string|UnitEnum|null $navigationGroup = 'MANAGEMENT';

    protected string $view = 'filament.admin.pages.patients';

    protected static ?string $title = 'Patients';

    protected static ?int $navigationSort = 11;

    public string $search = '';

    public string $therapistSearch = '';

    /** @var list<string> */
    public array $selectedIds = [];

    /** @var list<array{encrypted_id: string, name: string, type: ?string}> */
    public array $therapistSuggestions = [];

    public bool $showDeleteModal = false;

    #[Locked]
    public string $deletingEncryptedId = '';

    public string $deleteConfirmText = '';

    public string $deletingPatientName = '';

    public bool $showAddPatient = false;

    public string $addPhone = '';

    public string $addFirstName = '';

    public string $addLastName = '';

    public string $addMiddleName = '';

    public string $addDob = '';

    public string $addGender = '';

    public string $addEmail = '';

    public string $addTherapistSearch = '';

    #[Locked]
    public int $addTherapistProfileId = 0;

    #[Locked]
    public int $addExistingUserId = 0;

    /** @var list<array<string, mixed>> */
    public array $addSearchResults = [];

    public string $addSearchState = 'idle';

    public bool $addExistingSelected = false;

    /** @var list<array{encrypted_id: string, name: string, type: ?string}> */
    public array $addTherapistSuggestions = [];

    protected IAdminPatientService $service;

    public function boot(IAdminPatientService $service): void
    {
        $this->service = $service;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedTherapistSearch(): void
    {
        $this->resetPage();
        $this->refreshTherapistSuggestions();
    }

    public function updatedAddTherapistSearch(): void
    {
        $this->refreshAddTherapistSuggestions();
    }

    public function clearSelection(): void
    {
        $this->selectedIds = [];
    }

    public function bulkEnableComingSoon(): void
    {
        $this->notifyComingSoon('Bulk enable accounts');
    }

    public function bulkDisableComingSoon(): void
    {
        $this->notifyComingSoon('Bulk disable accounts');
    }

    public function disableAccountComingSoon(string $encryptedId): void
    {
        $this->setAccountActive($encryptedId, false);
    }

    public function enableAccountComingSoon(string $encryptedId): void
    {
        $this->setAccountActive($encryptedId, true);
    }

    public function openDeleteModal(string $encryptedId, string $patientName): void
    {
        $this->deletingEncryptedId = $encryptedId;
        $this->deletingPatientName = $patientName;
        $this->deleteConfirmText = '';
        $this->showDeleteModal = true;
    }

    public function confirmDelete(): void
    {
        if ($this->deleteConfirmText !== 'DELETE' || $this->deletingEncryptedId === '') {
            return;
        }

        $patientId = EncryptedId::decode($this->deletingEncryptedId);

        $this->service->deletePatient($patientId);

        $this->showDeleteModal = false;
        $this->deletingEncryptedId = '';
        $this->deleteConfirmText = '';
        $this->deletingPatientName = '';

        Notification::make()
            ->title('Patient removed')
            ->success()
            ->duration(3000)
            ->send();
    }

    public function closeDeleteModal(): void
    {
        $this->showDeleteModal = false;
        $this->deletingEncryptedId = '';
        $this->deleteConfirmText = '';
        $this->deletingPatientName = '';
    }

    public function openAddPatient(): void
    {
        $this->closeAddPatient();
        $this->showAddPatient = true;
    }

    public function searchForPatient(): void
    {
        $this->validate([
            'addPhone' => ['nullable', 'string', 'min:4'],
            'addFirstName' => ['nullable', 'string', 'max:100'],
            'addLastName' => ['nullable', 'string', 'max:100'],
        ], [
            'addPhone.min' => 'Enter at least 4 digits of phone number to search.',
        ]);

        $filledFields = collect([
            'phone' => ! blank($this->addPhone)
                && strlen((string) preg_replace('/\D+/', '', $this->addPhone)) >= 4,
            'firstName' => ! blank($this->addFirstName),
            'lastName' => ! blank($this->addLastName),
            'dob' => ! blank($this->addDob),
            'email' => ! blank($this->addEmail),
        ])->filter()->count();

        if ($filledFields < 2) {
            $this->addError(
                'addPhone',
                'Fill in at least 2 fields (phone, name, date of birth, or email) to search.',
            );

            return;
        }

        $result = $this->service->searchUsersForCreate([
            'phone' => $this->addPhone,
            'firstName' => $this->addFirstName,
            'lastName' => $this->addLastName,
            'dob' => $this->addDob,
            'email' => $this->addEmail,
        ]);

        $this->addSearchState = $result['state'];
        $this->addSearchResults = $result['results'];
        $this->addExistingSelected = false;
        $this->addExistingUserId = 0;
    }

    public function selectExistingUser(int $userId): void
    {
        $match = collect($this->addSearchResults)->firstWhere('user_id', $userId);

        if ($match === null) {
            return;
        }

        $this->addExistingUserId = $userId;
        $this->addExistingSelected = true;
        $this->addFirstName = (string) ($match['first_name'] ?? '');
        $this->addLastName = (string) ($match['last_name'] ?? '');
        $this->addMiddleName = (string) ($match['middle_name'] ?? '');
        $this->addPhone = (string) ($match['phone'] ?? '');
        $this->addDob = (string) ($match['dob_raw'] ?? '');
        $this->addGender = (string) ($match['gender'] ?? '');
        $this->addEmail = (string) ($match['email'] ?? '');
    }

    public function forceCreateFromSearch(): void
    {
        $this->addSearchState = 'notfound';
        $this->addSearchResults = [];
        $this->addExistingSelected = false;
        $this->addExistingUserId = 0;
    }

    public function selectAddTherapist(int $profileId, string $name): void
    {
        $this->addTherapistProfileId = $profileId;
        $this->addTherapistSearch = $name;
        $this->addTherapistSuggestions = [];
    }

    public function createPatient(): void
    {
        if ($this->addSearchState === 'idle') {
            return;
        }

        if ($this->addSearchState === 'results' && $this->addExistingUserId === 0) {
            $this->addError('addFirstName', 'Select an existing patient or choose to create a new one.');

            return;
        }

        $isExisting = $this->addExistingUserId > 0;

        if (! $isExisting) {
            if (! blank($this->addPhone)) {
                $existingUser = app(IPatientSearchService::class)
                    ->userByNormalizedPhone($this->addPhone);

                if ($existingUser !== null) {
                    Cache::forget(PatientRepository::PATIENT_USER_LIST_KEY);
                    $this->addError(
                        'addPhone',
                        'A patient with this phone number already exists. Search again and select them from the results.',
                    );
                    $this->addSearchState = 'idle';
                    $this->addSearchResults = [];

                    return;
                }
            }

            $this->validate([
                'addPhone' => ['nullable', 'string', 'regex:/^\+[1-9]\d{6,14}$/'],
                'addFirstName' => ['required', 'string', 'max:100'],
                'addLastName' => ['required', 'string', 'max:100'],
                'addMiddleName' => ['nullable', 'string', 'max:100'],
                'addDob' => ['required', 'date', 'before:today', 'after:1900-01-01'],
                'addGender' => ['required', 'string', 'in:male,female,Male,Female'],
                'addEmail' => ['nullable', 'email', 'max:255'],
            ], [
                'addPhone.regex' => 'Phone must start with + followed by digits (e.g. +9613000001).',
                'addFirstName.required' => 'First name is required.',
                'addLastName.required' => 'Last name is required.',
                'addDob.required' => 'Date of birth is required.',
                'addDob.before' => 'Date of birth must be in the past.',
                'addGender.required' => 'Gender is required.',
                'addGender.in' => 'Gender must be either Male or Female.',
            ]);
        }

        $email = trim($this->addEmail);
        $middleName = trim($this->addMiddleName);
        $phone = trim($this->addPhone);
        $dob = trim($this->addDob);
        $gender = trim($this->addGender);

        app(AdminCreatePatientAction::class)->execute(new AdminCreatePatientData(
            phone: $phone !== '' ? $phone : null,
            firstName: $this->addFirstName,
            lastName: $this->addLastName,
            middleName: $middleName !== '' ? $middleName : null,
            dateOfBirth: $dob !== '' ? $dob : '1990-01-01',
            gender: $gender !== '' ? $gender : 'male',
            email: $email !== '' ? $email : null,
            therapistProfileId: $this->addTherapistProfileId > 0 ? $this->addTherapistProfileId : null,
            existingUserId: $isExisting ? $this->addExistingUserId : null,
        ));

        $this->closeAddPatient();
        $this->resetPage();

        Notification::make()
            ->title('Patient created')
            ->success()
            ->duration(3000)
            ->send();
    }

    public function closeAddPatient(): void
    {
        $this->showAddPatient = false;
        $this->addPhone = '';
        $this->addFirstName = '';
        $this->addLastName = '';
        $this->addMiddleName = '';
        $this->addDob = '';
        $this->addGender = '';
        $this->addEmail = '';
        $this->addTherapistSearch = '';
        $this->addTherapistProfileId = 0;
        $this->addExistingUserId = 0;
        $this->addSearchResults = [];
        $this->addSearchState = 'idle';
        $this->addExistingSelected = false;
        $this->addTherapistSuggestions = [];
        $this->resetErrorBag();
        $this->resetValidation();
    }

    protected function getViewData(): array
    {
        $paginator = $this->service->list(
            new AdminPatientFilterData(
                search: $this->search !== '' ? $this->search : null,
                therapistSearch: $this->therapistSearch !== '' ? $this->therapistSearch : null,
            ),
            self::PER_PAGE,
        );

        return [
            'patients' => $paginator->through(fn (Patient $patient): array => $this->presentRow($patient)),
            'stats' => $this->service->stats(),
            'paginator' => $paginator,
        ];
    }

    /**
     * @return array{
     *     encrypted_id: string,
     *     name: string,
     *     initials: string,
     *     file_no: string,
     *     discipline: ?string,
     *     therapist_name: ?string,
     *     therapist_discipline: ?string,
     *     therapist_encrypted_id: ?string,
     *     email: ?string,
     *     phone: ?string,
     *     status: string,
     * }
     */
    private function presentRow(Patient $patient): array
    {
        $user = $patient->user;
        $therapist = $patient->therapist;
        $therapistUser = $therapist?->user;

        $patientName = trim(($user?->first_name ?? '').' '.($user?->last_name ?? ''));
        $therapistName = trim(($therapistUser?->first_name ?? '').' '.($therapistUser?->last_name ?? ''));

        return [
            'encrypted_id' => EncryptedId::encode((int) $patient->id),
            'name' => $patientName !== '' ? $patientName : '—',
            'initials' => $patient->initials() !== '' ? $patient->initials() : '—',
            'file_no' => (string) $patient->file_no,
            'discipline' => $therapist?->type?->value,
            'therapist_name' => $therapistName !== '' ? $therapistName : null,
            'therapist_discipline' => $therapist?->type?->value,
            'therapist_encrypted_id' => $therapist !== null
                ? encrypt((int) $therapist->id)
                : null,
            'email' => $user?->email,
            'phone' => $user?->phone,
            'status' => $patient->is_active ? 'Active' : 'Disabled',
        ];
    }

    private function setAccountActive(string $encryptedId, bool $active): void
    {
        $patientId = EncryptedId::decode($encryptedId);

        $this->service->setActiveStatus($patientId, $active);

        Notification::make()
            ->title($active ? 'Patient account enabled' : 'Patient account disabled')
            ->success()
            ->duration(3000)
            ->send();
    }

    private function refreshTherapistSuggestions(): void
    {
        $this->therapistSuggestions = $this->buildTherapistSuggestions(trim($this->therapistSearch));
    }

    private function refreshAddTherapistSuggestions(): void
    {
        $this->addTherapistSuggestions = $this->buildTherapistSuggestions(trim($this->addTherapistSearch));
    }

    /**
     * @return list<array{encrypted_id: string, name: string, type: ?string, profile_id: int}>
     */
    private function buildTherapistSuggestions(string $term): array
    {
        if ($term === '') {
            return [];
        }

        $like = '%'.strtolower($term).'%';
        $phoneLike = '%'.$term.'%';

        $rows = TherapistProfile::withoutGlobalScopes()
            ->with('user')
            ->join('users', 'users.id', '=', 'therapist_profiles.user_id')
            ->where(function ($q) use ($like, $phoneLike): void {
                $q->whereRaw('LOWER(users.first_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(users.last_name) LIKE ?', [$like])
                    ->orWhereRaw("LOWER(CONCAT(users.first_name, ' ', users.last_name)) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(users.email, '')) LIKE ?", [$like])
                    ->orWhere('users.phone', 'like', $phoneLike);
            })
            ->orderBy('users.first_name')
            ->select('therapist_profiles.*')
            ->limit(8)
            ->get();

        return $rows
            ->map(static function (TherapistProfile $profile): array {
                $user = $profile->user;
                $name = trim(($user?->first_name ?? '').' '.($user?->last_name ?? ''));

                return [
                    'profile_id' => (int) $profile->id,
                    'encrypted_id' => encrypt((int) $profile->id),
                    'name' => $name !== '' ? $name : '—',
                    'type' => $profile->type?->value,
                ];
            })
            ->values()
            ->all();
    }

    private function notifyComingSoon(string $action): void
    {
        Notification::make()
            ->title($action.' — coming soon')
            ->body('This action will be available in a follow-up.')
            ->success()
            ->duration(3000)
            ->send();
    }
}
