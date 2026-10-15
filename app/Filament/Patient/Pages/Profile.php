<?php

declare(strict_types=1);

namespace App\Filament\Patient\Pages;

use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\Patients\Actions\Patient\SetPatientAppointmentRemindersAction;
use App\Domains\Patients\Actions\TransferGuardianPortalAccessAction;
use App\Domains\Patients\Actions\UpdateSharedPatientIdentityAction;
use App\Domains\Patients\DTO\Patient\SetPatientAppointmentRemindersData;
use App\Domains\Patients\DTO\Patient\UpdateSharedPatientIdentityData;
use App\Domains\Patients\DTO\TransferGuardianPortalAccessData;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Requests\UpdatePhysioPatientProfileRules;
use App\Domains\Patients\Services\PatientIdentityService;
use App\Domains\Patients\Support\NationalityHelper;
use App\Domains\Users\DTO\UpdateAuthenticatedUserPasswordDTO;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Domains\Users\Services\UserService;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\PhoneNumberRules;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;

class Profile extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-circle';

    protected string $view = 'filament.patient.pages.profile';

    protected static ?string $title = 'Profile';

    protected static ?string $navigationLabel = 'Profile';

    protected static ?int $navigationSort = 5;

    /** Scopes identity editing to a visible `patients.id` row. */
    public ?int $selectedPatientId = null;

    public string $firstName = '';

    public string $lastName = '';

    public string $middleName = '';

    public string $dateOfBirth = '';

    public string $gender = '';

    public string $phone = '';

    public string $email = '';

    public ?string $nationality = null;

    public string $nationalityOther = '';

    public string $bloodType = '';

    public string $address = '';

    public string $currentPassword = '';

    public string $newPassword = '';

    public string $newPasswordConfirmation = '';

    public bool $showPhoneTransferConfirmModal = false;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPatient(), 403);

        if ($this->selectedPatientId === null) {
            $first = $this->visiblePatients->first();
            if ($first !== null) {
                $this->selectedPatientId = (int) $first->id;
            }
        }

        $this->fillFormFromSelection();
    }

    /**
     * All patient rows visible to the authenticated user (own + guardian-linked).
     *
     * @return Collection<int, Patient>
     */
    #[Computed]
    public function visiblePatients(): Collection
    {
        return app(PatientPortalService::class)
            ->listVisiblePatientsForViewer((int) auth()->id());
    }

    /**
     * One representative patient row per distinct identity (`users.id`).
     *
     * @return Collection<int, Patient>
     */
    #[Computed]
    public function identityTargets(): Collection
    {
        return $this->visiblePatients
            ->groupBy('user_id')
            ->map(static fn (Collection $group): Patient => $group->first())
            ->values();
    }

    #[Computed]
    public function selectedPatient(): ?Patient
    {
        if ($this->selectedPatientId === null) {
            return null;
        }

        return $this->visiblePatients->firstWhere('id', $this->selectedPatientId);
    }

    #[Computed]
    public function selectedTargetUser(): ?User
    {
        return $this->selectedPatient?->user;
    }

    #[Computed]
    public function showIdentitySelector(): bool
    {
        return $this->identityTargets->count() > 1;
    }

    #[Computed]
    public function isEditingAsGuardian(): bool
    {
        $target = $this->selectedTargetUser;

        return $target !== null && (int) $target->id !== (int) auth()->id();
    }

    #[Computed]
    public function guardedDisplayName(): ?string
    {
        $user = $this->selectedTargetUser;
        if ($user === null) {
            return null;
        }

        $name = trim(collect([$user->first_name, $user->last_name])->filter()->implode(' '));

        return $name !== '' ? $name : null;
    }

    #[Computed]
    public function showPasswordSection(): bool
    {
        return ! $this->isEditingAsGuardian;
    }

    #[Computed]
    public function currentGuardianLink(): ?GuardianPatient
    {
        if (! $this->isEditingAsGuardian) {
            return null;
        }

        $patient = $this->selectedPatient;
        if ($patient === null) {
            return null;
        }

        return app(PatientPortalService::class)
            ->findActiveGuardianLink((int) auth()->id(), (int) $patient->id);
    }

    #[Computed]
    public function canEndGuardianAccess(): bool
    {
        if (! $this->isEditingAsGuardian || $this->currentGuardianLink === null) {
            return false;
        }

        $phone = app(PhoneE164Normalizer::class)->formatOrBlank($this->phone);

        return $phone !== null && preg_match('/^\+961[0-9]{6,10}$/', $phone) === 1;
    }

    #[Computed]
    public function phoneTransferOldNumber(): string
    {
        return trim((string) (auth()->user()?->phone ?? ''));
    }

    #[Computed]
    public function phoneTransferNewNumber(): string
    {
        return trim($this->phone);
    }

    public function openPhoneTransferConfirmModal(): void
    {
        abort_unless($this->currentGuardianLink !== null, 403);
        abort_unless($this->canEndGuardianAccess, 403);

        $this->resetValidation();
        $this->showPhoneTransferConfirmModal = true;
    }

    public function cancelPhoneTransferAccess(): void
    {
        $this->showPhoneTransferConfirmModal = false;
    }

    public function confirmPhoneTransferAccess(): void
    {
        $link = $this->currentGuardianLink;
        abort_unless($link !== null, 403);
        abort_unless($this->canEndGuardianAccess, 403);

        $targetPatient = $this->selectedPatient;
        if ($targetPatient !== null) {
            $this->authorize('update', $targetPatient);
        }

        $patientPhone = app(PhoneE164Normalizer::class)->formatOrBlank($this->phone) ?? '';

        app(TransferGuardianPortalAccessAction::class)->execute(new TransferGuardianPortalAccessData(
            guardianPatientId: (int) $link->id,
            actorUserId: (int) auth()->id(),
            patientPhone: $patientPhone,
        ));

        $this->showPhoneTransferConfirmModal = false;

        unset($this->visiblePatients);
        unset($this->selectedPatient);
        unset($this->selectedTargetUser);
        unset($this->identityTargets);
        unset($this->currentGuardianLink);

        $remaining = $this->visiblePatients;
        $this->selectedPatientId = $remaining->first()?->id;
        $this->fillFormFromSelection();

        Notification::make()
            ->title('Access transferred')
            ->body('Portal access has moved to the patient\'s phone number. They will receive a WhatsApp activation link.')
            ->success()
            ->send();
    }

    public function selectPatient(int $patientId): void
    {
        if (! $this->visiblePatients->contains('id', $patientId)) {
            return;
        }

        $this->selectedPatientId = $patientId;
        $this->resetValidation();
        $this->fillFormFromSelection();
    }

    public function saveProfile(): void
    {
        $targetUser = $this->selectedTargetUser;
        $targetPatient = $this->selectedPatient;

        if ($targetUser === null || $targetPatient === null) {
            abort(404);
        }

        $this->authorize('update', $targetPatient);

        $targetUserId = (int) $targetUser->id;

        $this->phone = app(PhoneE164Normalizer::class)->formatOrBlank($this->phone) ?? '';

        $this->validate(
            array_merge(
                UpdatePhysioPatientProfileRules::patientPortalIdentityRules(
                    $targetUserId,
                    ! $this->isEditingAsGuardian,
                ),
                UpdatePhysioPatientProfileRules::patientPortalContactRules(),
            ),
            $this->profileValidationMessages(),
        );

        $identityData = $this->buildChangedIdentityData($targetUser);

        if ($this->identityDataIsEmpty($identityData)) {
            Notification::make()
                ->title('No changes to save.')
                ->info()
                ->send();

            return;
        }

        $actorUserId = (int) auth()->id();
        $oldPhone = trim((string) ($targetUser->phone ?? ''));
        $needsPhoneTransfer = $identityData->phone !== null
            && app(PatientIdentityService::class)->requiresGuardianPhoneTransferConfirmation(
                $targetUser,
                $actorUserId,
                $oldPhone !== '' ? $oldPhone : null,
                trim($this->phone) !== '' ? trim($this->phone) : null,
            );

        $dataToSave = $needsPhoneTransfer
            ? $this->identityDataWithoutPhone($identityData)
            : $identityData;

        if (! $this->identityDataIsEmpty($dataToSave)) {
            try {
                app(UpdateSharedPatientIdentityAction::class)->execute(
                    $targetUserId,
                    $dataToSave,
                    $actorUserId,
                    UserRole::Patient->value,
                );
            } catch (ValidationException $exception) {
                foreach ($exception->errors() as $field => $messages) {
                    $formField = match ($field) {
                        'phone' => 'phone',
                        'email' => 'email',
                        default => $field,
                    };

                    $this->addError($formField, $messages[0] ?? 'Invalid value.');
                }

                return;
            }

            $submittedPhone = trim($this->phone);

            $this->refreshIdentityFormFromDb();

            if ($needsPhoneTransfer) {
                $this->phone = $submittedPhone;
            }
        }

        if ($needsPhoneTransfer) {
            $this->showPhoneTransferConfirmModal = true;

            if ($this->identityDataIsEmpty($dataToSave)) {
                return;
            }

            Notification::make()
                ->title('Profile updated')
                ->body('Confirm the phone transfer to finish moving portal login to the patient.')
                ->info()
                ->send();

            return;
        }

        Notification::make()
            ->title('Profile updated successfully.')
            ->success()
            ->send();
    }

    #[Computed]
    public function remindersEnabled(): bool
    {
        return (bool) ($this->selectedPatient?->appointment_reminders_enabled ?? true);
    }

    public function saveReminderPreference(bool $enabled): void
    {
        abort_unless(auth()->user()?->isPatient(), 403);

        $patient = $this->selectedPatient;
        abort_if($patient === null, 403);

        try {
            app(SetPatientAppointmentRemindersAction::class)->execute(
                new SetPatientAppointmentRemindersData((int) $patient->id, (int) auth()->id(), $enabled),
            );
        } catch (AuthorizationException) {
            abort(403);
        }

        unset($this->visiblePatients, $this->selectedPatient, $this->remindersEnabled);

        Notification::make()
            ->title($enabled ? 'Appointment reminders are on.' : 'Appointment reminders are off.')
            ->success()
            ->send();
    }

    public function savePassword(): void
    {
        abort_unless($this->showPasswordSection, 403);

        /** @var User $user */
        $user = auth()->user();
        $this->authorize('updatePassword', $user);

        $this->validate([
            'currentPassword' => ['required', 'string'],
            'newPassword' => ['required', 'string', Password::min(8)],
            'newPasswordConfirmation' => ['required', 'string', 'same:newPassword'],
        ]);

        if (! Hash::check($this->currentPassword, $user->password)) {
            $this->addError('currentPassword', 'The current password is incorrect.');

            return;
        }

        app(UserService::class)->updatePassword(
            $user,
            UpdateAuthenticatedUserPasswordDTO::fromArray([
                'password' => $this->newPassword,
                'confirm_password' => $this->newPasswordConfirmation,
            ]),
        );

        $this->reset(['currentPassword', 'newPassword', 'newPasswordConfirmation']);

        Notification::make()
            ->title('Password updated successfully.')
            ->success()
            ->send();
    }

    private function fillFormFromSelection(): void
    {
        $user = $this->selectedTargetUser;
        $patient = $this->selectedPatient;

        if ($user === null || $patient === null) {
            $this->resetProfileForm();

            return;
        }

        $this->fillFormFromUser($user);
        $this->applyPortalContactToForm(
            $user->nationality,
            $user->blood_type,
            $user->address,
        );
    }

    /**
     * #[Computed] patient/user collections are request-cached by Livewire.
     * Reload from DB after identity saves so the form and display stay in sync.
     */
    private function refreshIdentityFormFromDb(): void
    {
        unset($this->visiblePatients);
        unset($this->selectedPatient);
        unset($this->selectedTargetUser);
        unset($this->identityTargets);

        $this->fillFormFromSelection();
    }

    private function fillFormFromUser(User $user): void
    {
        $this->firstName = (string) ($user->first_name ?? '');
        $this->lastName = (string) ($user->last_name ?? '');
        $this->middleName = (string) ($user->middle_name ?? '');
        $this->dateOfBirth = $user->date_of_birth?->format('Y-m-d') ?? '';
        $gender = strtolower((string) ($user->gender ?? ''));
        $this->gender = in_array($gender, ['male', 'female'], true) ? $gender : '';
        $this->phone = (string) ($user->phone ?? '');
        $this->email = (string) ($user->email ?? '');
    }

    private function applyPortalContactToForm(?string $nationality, ?string $bloodType, ?string $address): void
    {
        $nat = NationalityHelper::normalizeForStorage($nationality);

        if ($nat === null || $nat === '') {
            $this->nationality = null;
            $this->nationalityOther = '';
        } elseif (NationalityHelper::isValid($nat)) {
            $this->nationality = $nat;
            $this->nationalityOther = '';
        } else {
            $this->nationality = null;
            $this->nationalityOther = '';
        }

        $this->bloodType = (string) ($bloodType ?? '');
        $this->address = (string) ($address ?? '');
    }

    private function resetProfileForm(): void
    {
        $this->reset([
            'firstName',
            'lastName',
            'middleName',
            'dateOfBirth',
            'gender',
            'phone',
            'email',
            'nationality',
            'nationalityOther',
            'bloodType',
            'address',
        ]);
    }

    private function profileValidationMessages(): array
    {
        return [
            'phone.regex' => PhoneNumberRules::invalidMessage(),
        ];
    }

    private function buildChangedIdentityData(User $user): UpdateSharedPatientIdentityData
    {
        $resolvedNationality = $this->resolvedNationalityForSave();

        return new UpdateSharedPatientIdentityData(
            firstName: $this->fieldChanged($user->first_name, $this->firstName)
                ? $this->firstName
                : null,
            lastName: $this->fieldChanged($user->last_name, $this->lastName)
                ? $this->lastName
                : null,
            middleName: $this->nullableFieldChanged($user->middle_name, $this->middleName)
                ? $this->middleName
                : null,
            dateOfBirth: $this->dateFieldChanged($user->date_of_birth, $this->dateOfBirth)
                ? $this->dateOfBirth
                : null,
            gender: $this->fieldChanged($user->gender, $this->gender)
                ? $this->gender
                : null,
            phone: $this->fieldChanged($user->phone, $this->phone)
                ? $this->phone
                : null,
            email: $this->nullableFieldChanged($user->email, $this->email)
                ? $this->email
                : null,
            nationality: $this->nullableFieldChanged($user->nationality, $resolvedNationality ?? '')
                ? $resolvedNationality
                : null,
            bloodType: $this->nullableFieldChanged($user->blood_type, $this->bloodType)
                ? $this->bloodType
                : null,
            address: $this->nullableFieldChanged($user->address, $this->address)
                ? $this->address
                : null,
        );
    }

    private function identityDataWithoutPhone(UpdateSharedPatientIdentityData $data): UpdateSharedPatientIdentityData
    {
        return new UpdateSharedPatientIdentityData(
            firstName: $data->firstName,
            lastName: $data->lastName,
            middleName: $data->middleName,
            dateOfBirth: $data->dateOfBirth,
            gender: $data->gender,
            phone: null,
            email: $data->email,
            nationality: $data->nationality,
            bloodType: $data->bloodType,
            address: $data->address,
        );
    }

    private function identityDataIsEmpty(UpdateSharedPatientIdentityData $data): bool
    {
        return $data->firstName === null
            && $data->lastName === null
            && $data->middleName === null
            && $data->dateOfBirth === null
            && $data->gender === null
            && $data->phone === null
            && $data->email === null
            && $data->nationality === null
            && $data->bloodType === null
            && $data->address === null;
    }

    private function resolvedNationalityForSave(): ?string
    {
        $preset = trim((string) ($this->nationality ?? ''));

        if ($preset === '') {
            return null;
        }

        return NationalityHelper::normalizeForStorage($preset);
    }

    private function fieldChanged(?string $original, string $submitted): bool
    {
        return trim((string) ($original ?? '')) !== trim($submitted);
    }

    private function nullableFieldChanged(?string $original, string $submitted): bool
    {
        $originalNormalized = trim((string) ($original ?? ''));
        $submittedNormalized = trim($submitted);

        return $originalNormalized !== $submittedNormalized;
    }

    private function dateFieldChanged(?Carbon $original, string $submitted): bool
    {
        $originalFormatted = $original?->format('Y-m-d') ?? '';
        $submittedFormatted = trim($submitted);

        return $originalFormatted !== $submittedFormatted;
    }
}
