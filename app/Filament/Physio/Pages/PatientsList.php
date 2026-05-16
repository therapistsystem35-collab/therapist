<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Patients\Actions\Patient\CreatePatientAction;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Requests\StorePhysioPatientRequest;
use App\Core\Support\EncryptedId;
use App\Filament\Physio\Patients\Pages\PatientProfile;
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
     * @var array<string, string>
     */
    public array $createForm = [
        'first_name' => '',
        'middle_name' => '',
        'last_name' => '',
        'dob' => '',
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
            ->listForTherapist((int) auth()->id(), $this->search !== '' ? $this->search : null);
    }

    public function openAddPatientModal(): void
    {
        $this->resetErrorBag();
        $this->resetValidation();
        $this->resetCreateForm();
        $this->showAddPatientModal = true;
    }

    public function closeAddPatientModal(): void
    {
        $this->resetCreateForm();
        $this->resetErrorBag();
        $this->resetValidation();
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

        if ($email !== '' && $this->emailExistsInUsers($email)) {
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
            dob: $this->createForm['dob'],
            gender: $this->createForm['gender'],
            phone: $phone,
            email: $email !== '' ? $email : null,
        );

        $patient = app(CreatePatientAction::class)->execute($data);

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
            'dob' => '',
            'gender' => '',
            'phone' => '',
            'email' => '',
        ];
    }

    private function phoneExistsForTherapist(string $phone): bool
    {
        $therapistUserId = (int) auth()->id();

        $patientUserIds = DB::table('patient_therapist_visits')
            ->where('therapist_user_id', $therapistUserId)
            ->pluck('patient_user_id');

        if ($patientUserIds->isEmpty()) {
            return false;
        }

        return Patient::query()
            ->whereIn('user_id', $patientUserIds)
            ->get()
            ->contains(fn (Patient $patient): bool => $patient->phone === $phone);
    }

    private function emailExistsInUsers(string $email): bool
    {
        return DB::table('users')
            ->where('email', $email)
            ->exists();
    }
}
