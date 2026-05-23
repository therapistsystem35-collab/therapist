<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Patients\Actions\Patient\CreatePatientAction;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Requests\StorePhysioPatientRequest;
use App\Domains\Users\Models\User;
use App\Core\Support\EncryptedId;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use Carbon\CarbonInterface;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PatientsList extends Page
{
    public bool $showAddPatientModal = false;

    public string $search = '';

    /**
     * Tri-state status filter for the patient list.
     *
     *  - null       → show every patient (default)
     *  - 'active'   → only patients with `is_active = true`
     *  - 'inactive' → only patients with `is_active = false`
     */
    public ?string $statusFilter = null;

    public string $dropdownSearch = '';

    public bool $showDropdown = false;

    /**
     * Encrypted users.id when the therapist picked an existing user from the
     * dropdown. Null means "creating a brand-new patient (and a new users row)".
     */
    public ?string $existingUserId = null;

    /**
     * @var array<int, array<string, string|null>>
     */
    public array $dropdownResults = [];

    /**
     * @var array<string, string>
     */
    public array $createForm = [
        'first_name' => '',
        'middle_name' => '',
        'last_name' => '',
        'date_of_birth' => '',
        'gender' => '',
        'phone' => '',
        'email' => '',
    ];

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationLabel = 'Patients';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'patients';

    protected string $view = 'filament.physio.pages.patients';

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->authorize('viewAny', Patient::class);
    }

    public function getPatientsProperty(): Collection
    {
        return app(IPatientService::class)
            ->listForTherapist(
                (int) auth()->id(),
                $this->search !== '' ? $this->search : null,
                null,
                $this->statusFilter,
            );
    }

    public function openDropdown(): void
    {
        $this->showDropdown = true;
        $this->loadDropdownResults();
    }

    public function closeDropdown(): void
    {
        $this->showDropdown = false;
    }

    public function updatedDropdownSearch(): void
    {
        $this->showDropdown = true;
        $this->loadDropdownResults();
    }

    public function goToPatient(string $encryptedId): void
    {
        $this->showDropdown = false;

        $this->redirect(
            PatientProfile::getUrl(['patient_id' => $encryptedId], panel: 'physio'),
        );
    }

    public function prefillFromUser(string $encryptedUserId): void
    {
        $userId = EncryptedId::decode($encryptedUserId);

        $user = User::query()->findOrFail($userId);

        $dateOfBirth = $user->date_of_birth;

        // Skip legacy placeholder emails (some users were seeded with
        // "<slug>@patients.internal" before email became nullable). They are not
        // real addresses and must not be presented back to the therapist.
        $rawEmail = $user->email !== null ? (string) $user->email : '';
        $email = ($rawEmail !== '' && ! str_ends_with($rawEmail, '@patients.internal'))
            ? $rawEmail
            : '';

        $this->resetErrorBag();
        $this->resetValidation();

        // Pre-fill the Add Patient modal directly without invoking
        // openAddPatientModal(), which would reset the form and wipe the values.
        $this->createForm = [
            'first_name' => (string) ($user->first_name ?? ''),
            'middle_name' => (string) ($user->middle_name ?? ''),
            'last_name' => (string) ($user->last_name ?? ''),
            'date_of_birth' => $dateOfBirth instanceof CarbonInterface
                ? $dateOfBirth->format('Y-m-d')
                : (string) ($dateOfBirth ?? ''),
            'gender' => (string) ($user->gender ?? ''),
            'phone' => (string) ($user->phone ?? ''),
            'email' => $email,
        ];

        // Keep the user id encrypted in component state — never expose the raw int.
        $this->existingUserId = $encryptedUserId;

        $this->closeDropdown();
        $this->showAddPatientModal = true;
    }

    private function loadDropdownResults(): void
    {
        $therapistProfileId = (int) (auth()->user()?->therapistProfile?->id ?? 0);

        if ($therapistProfileId === 0) {
            $this->dropdownResults = [];

            return;
        }

        $results = app(IPatientRepository::class)->searchDropdown(
            $therapistProfileId,
            blank($this->dropdownSearch) ? null : $this->dropdownSearch,
            5,
        );

        $this->dropdownResults = $results->map(function (object $patient): array {
            $firstName = (string) ($patient->first_name ?? '');
            $middleName = (string) ($patient->middle_name ?? '');
            $lastName = (string) ($patient->last_name ?? '');

            $fullName = trim(implode(' ', array_filter([
                $firstName !== '' ? $firstName : null,
                $middleName !== '' ? $middleName : null,
                $lastName !== '' ? $lastName : null,
            ])));

            $patientRowId = isset($patient->patient_id) && $patient->patient_id !== null
                ? (int) $patient->patient_id
                : null;

            return [
                'encrypted_user_id' => EncryptedId::encode((int) $patient->id),
                'encrypted_patient_id' => $patientRowId !== null
                    ? EncryptedId::encode($patientRowId)
                    : null,
                'file_no' => $patient->file_no !== null ? (string) $patient->file_no : null,
                'is_my_patient' => (bool) ($patient->is_my_patient ?? false),
                'full_name' => $fullName,
                'phone' => isset($patient->phone) && $patient->phone !== '' ? (string) $patient->phone : null,
                'email' => isset($patient->email) && $patient->email !== '' ? (string) $patient->email : null,
                'initials' => strtoupper(
                    substr($firstName, 0, 1).substr($lastName, 0, 1),
                ),
            ];
        })->all();
    }

    public function openAddPatientModal(): void
    {
        $this->resetErrorBag();
        $this->resetValidation();
        $this->resetCreateForm();
        $this->existingUserId = null;
        $this->showAddPatientModal = true;
    }

    public function closeAddPatientModal(): void
    {
        $this->resetCreateForm();
        $this->resetErrorBag();
        $this->resetValidation();
        $this->existingUserId = null;
        $this->showAddPatientModal = false;
    }

    public function createPatient(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->authorize('create', Patient::class);

        $validator = Validator::make(
            ['createForm' => $this->createForm],
            StorePhysioPatientRequest::rules(),
            StorePhysioPatientRequest::messages(),
        );

        if ($validator->fails()) {
            $this->setErrorBag($validator->errors());
            $this->dispatch('scroll-to-first-error');

            return;
        }

        $phone = trim($this->createForm['phone']);
        $email = trim((string) ($this->createForm['email'] ?? ''));

        if ($this->phoneExistsForTherapist($phone)) {
            $this->addError(
                'createForm.phone',
                'A patient with this phone number already exists in your records.',
            );
            $this->dispatch('scroll-to-first-error');

            return;
        }

        // When linking an existing user the email is the user's own — they
        // already own that row in `users`. Skipping this duplicate check is
        // what makes the "existing user" path work; otherwise their own email
        // would falsely look like a conflict.
        if ($this->existingUserId === null && $email !== '' && $this->emailExistsInUsers($email)) {
            $this->addError(
                'createForm.email',
                'This email address is already registered.',
            );
            $this->dispatch('scroll-to-first-error');

            return;
        }

        $data = new CreatePatientData(
            therapistUserId: (int) auth()->id(),
            firstName: trim($this->createForm['first_name']),
            middleName: trim((string) ($this->createForm['middle_name'] ?? '')) !== ''
                ? trim((string) $this->createForm['middle_name'])
                : null,
            lastName: trim($this->createForm['last_name']),
            dateOfBirth: $this->createForm['date_of_birth'],
            gender: $this->createForm['gender'],
            phone: $phone,
            email: $email !== '' ? $email : null,
        );

        $therapistProfileId = (int) (auth()->user()?->therapistProfile?->id ?? 0);

        $patient = app(CreatePatientAction::class)->execute(
            $data,
            $therapistProfileId > 0 ? $therapistProfileId : null,
            $this->existingUserId !== null ? EncryptedId::decode($this->existingUserId) : null,
        );

        $this->closeAddPatientModal();

        Notification::make()
            ->title('Patient created')
            ->success()
            ->send();

        $this->redirect(PatientProfile::getUrl(['patient_id' => EncryptedId::encode((int) $patient->id)], panel: 'physio'));
    }

    public function getTitle(): string
    {
        return 'Patients';
    }

    public function getSubheading(): ?string
    {
        return 'Search, filter, and access patient records quickly.';
    }

    /**
     * @return array<Action|\Filament\Actions\ActionGroup>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('createPatient')
                ->label('+ Add Patient')
                ->action(fn (): mixed => $this->openAddPatientModal()),
        ];
    }

    private function resetCreateForm(): void
    {
        $this->createForm = [
            'first_name' => '',
            'middle_name' => '',
            'last_name' => '',
            'date_of_birth' => '',
            'gender' => '',
            'phone' => '',
            'email' => '',
        ];
    }

    private function phoneExistsForTherapist(string $phone): bool
    {
        $therapistProfileId = (int) (auth()->user()?->therapistProfile?->id ?? 0);

        if ($therapistProfileId === 0) {
            return false;
        }

        return Patient::query()
            ->where('therapist_id', $therapistProfileId)
            ->with('user')
            ->get()
            ->contains(fn (Patient $patient): bool => $patient->user?->phone === $phone);
    }

    private function emailExistsInUsers(string $email): bool
    {
        return DB::table('users')
            ->where('email', $email)
            ->exists();
    }
}
