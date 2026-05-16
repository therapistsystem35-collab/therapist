<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Patients\Actions\Patient\CreatePatientAction;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Requests\StorePhysioPatientRequest;
use App\Domains\Patients\Models\Patient;
use App\Core\Support\EncryptedId;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

class PatientsList extends Page
{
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

    public function createPatient(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->authorize('create', Patient::class);

        $this->validate(StorePhysioPatientRequest::rules(), StorePhysioPatientRequest::messages());

        $data = new CreatePatientData(
            therapistUserId: (int) auth()->id(),
            firstName: trim($this->createForm['first_name']),
            middleName: trim((string) ($this->createForm['middle_name'] ?? '')) !== ''
                ? trim((string) $this->createForm['middle_name'])
                : null,
            lastName: trim($this->createForm['last_name']),
            dob: $this->createForm['dob'],
            gender: $this->createForm['gender'],
            phone: trim($this->createForm['phone']),
        );

        $patient = app(CreatePatientAction::class)->execute($data);

        $this->createForm = [
            'first_name' => '',
            'middle_name' => '',
            'last_name' => '',
            'dob' => '',
            'gender' => '',
            'phone' => '',
        ];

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
                ->livewireClickHandlerEnabled(false)
                ->extraAttributes([
                    'id' => 'open-create-patient-btn',
                    'data-open-create-patient-modal' => 'true',
                ]),
        ];
    }
}
