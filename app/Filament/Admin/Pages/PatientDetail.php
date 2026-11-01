<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Core\Auth\Actions\AdminResetUserPasswordAction;
use App\Core\Support\EncryptedId;
use App\Domains\PatientPortal\Enums\PortalAccessBadge;
use App\Domains\Patients\Actions\Admin\UpdateGuardianContactAction;
use App\Domains\Patients\Actions\RemoveGuardianRelationshipAction;
use App\Domains\Patients\DTO\Patient\AdminUpdateGuardianContactData;
use App\Domains\Patients\DTO\Patient\AdminUpdatePatientIdentityData;
use App\Domains\Patients\DTO\RemoveGuardianRelationshipData;
use App\Domains\Patients\Enums\BloodType;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\AdminPatientService;
use App\Domains\Patients\Support\NationalityHelper;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\NameCasing;
use App\Domains\Users\Support\PersonNameRules;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\PhoneNumberRules;
use App\Filament\Concerns\ConvertsFilamentBreadcrumbsToPageItems;
use App\Filament\Concerns\ManagesPatientPortalActivation;
use App\Http\Controllers\Spa\SpaController;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use RuntimeException;
use UnitEnum;

class PatientDetail extends Page
{
    use ConvertsFilamentBreadcrumbsToPageItems;
    use ManagesPatientPortalActivation {
        sendActivationLink as protected sendActivationLinkFromTrait;
    }

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-heart';

    protected static string|UnitEnum|null $navigationGroup = 'People';

    protected string $view = 'filament.admin.pages.patient-detail';

    protected static ?string $slug = 'patient-detail';

    protected static bool $shouldRegisterNavigation = false;

    #[Locked]
    public string $encryptedPatientId = '';

    public bool $isAccountActive = true;

    public bool $showRemoveGuardianModal = false;

    public bool $showEditGuardianModal = false;

    public ?int $pendingRemoveGuardianPatientId = null;

    public ?int $editingGuardianPatientId = null;

    public string $editGuardianFirstName = '';

    public string $editGuardianLastName = '';

    public string $editGuardianPhone = '';

    public string $editGuardianRelationship = '';

    public int $editingGuardianActivePatientCount = 0;

    public bool $editingGuardianHasClaimedAccount = false;

    public bool $editingIdentity = false;

    public string $editFirstName = '';

    public string $editLastName = '';

    public string $editMiddleName = '';

    public string $editDob = '';

    public string $editGender = '';

    public string $editEmail = '';

    public string $editPhone = '';

    public string $editNationality = '';

    public string $editNationalityOther = '';

    public string $editBloodType = '';

    public string $editAddress = '';

    public string $editPassword = '';

    public string $editPasswordConfirmation = '';

    protected AdminPatientService $service;

    public function boot(AdminPatientService $service): void
    {
        $this->service = $service;
    }

    public function mount(): void
    {
        $encrypted = (string) request()->query('patient', '');

        if ($encrypted === '') {
            abort(404);
        }

        $patientId = EncryptedId::decode($encrypted);

        $patient = Patient::query()->findOrFail($patientId);
        $this->authorize('view', $patient);

        if (
            config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('admin-dashboard', 'admin-dashboard/*')
        ) {
            $this->redirect('/next/admin-dashboard/patient-detail?patient='.rawurlencode($encrypted), navigate: false);

            return;
        }

        $this->encryptedPatientId = $encrypted;

        $user = $this->service->find($patientId);
        $this->isAccountActive = (bool) $user->is_active;

        if (request()->query('edit') === 'identity') {
            $this->startEditIdentity();
        }

        $this->syncActivationSendPhoneFromPatient();
    }

    public function getTitle(): string
    {
        return 'Patient details';
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    public function getBreadcrumbs(): array
    {
        return [
            Patients::getUrl(panel: 'admin') => 'Patients',
            null => 'Details',
        ];
    }

    public function togglePatientActive(): void
    {
        $this->setAccountActive(
            ! $this->isAccountActive,
            $this->isAccountActive ? 'Patient account disabled' : 'Patient account enabled',
        );
    }

    public function disableAccount(): void
    {
        $this->setAccountActive(false, 'Patient account disabled');
    }

    public function enableAccount(): void
    {
        $this->setAccountActive(true, 'Patient account enabled');
    }

    public function confirmDisableAccount(): void
    {
        $this->disableAccount();
    }

    protected function resolvePatientForPortalActivation(): ?Patient
    {
        if ($this->encryptedPatientId === '') {
            return null;
        }

        $patientId = EncryptedId::decode($this->encryptedPatientId);
        $user = $this->service->find($patientId);

        return $user?->patients->firstWhere('id', $patientId);
    }

    protected function authorizePortalActivationSend(Patient $patient): void
    {
        abort_unless(auth()->user()?->role === \App\Domains\Users\Enums\UserRole::Admin, 403);
    }

    public function startEditIdentity(): void
    {
        $user = $this->resolveUser();

        if ($user === null) {
            return;
        }

        $this->editFirstName = (string) ($user->first_name ?? '');
        $this->editLastName = (string) ($user->last_name ?? '');
        $this->editMiddleName = (string) ($user->middle_name ?? '');
        $this->editDob = $user->date_of_birth?->format('Y-m-d') ?? '';
        $this->editGender = $this->formatGenderForEdit($user->gender);
        $this->editEmail = (string) ($user->email ?? '');
        $this->editPhone = (string) ($user->phone ?? '');

        $this->applyNationalityToEditForm((string) ($user->nationality ?? ''));
        $this->editBloodType = (string) ($user->blood_type ?? '');
        $this->editAddress = (string) ($user->address ?? '');
        $this->editPassword = '';
        $this->editPasswordConfirmation = '';
        $this->editingIdentity = true;
    }

    public function saveIdentity(): void
    {
        $user = $this->resolveUser();

        if ($user === null) {
            return;
        }

        $patientRecordId = EncryptedId::decode($this->encryptedPatientId);
        $patient = Patient::query()->findOrFail($patientRecordId);
        $this->authorize('update', $patient);

        $this->editPhone = app(PhoneE164Normalizer::class)->format($this->editPhone) ?? '';

        $this->validate([
            'editFirstName' => PersonNameRules::required(),
            'editLastName' => PersonNameRules::required(),
            'editMiddleName' => PersonNameRules::optional(),
            'editDob' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'editGender' => ['nullable', 'in:male,female'],
            'editEmail' => ['nullable', 'email', 'max:255'],
            'editPhone' => PhoneNumberRules::optional(),
            'editNationality' => ['nullable', 'string', NationalityHelper::validationRule()],
            'editBloodType' => ['nullable', 'string', Rule::in(BloodType::values())],
            'editAddress' => ['nullable', 'string', 'max:500'],
            'editPassword' => ['nullable', 'string', 'min:8'],
            'editPasswordConfirmation' => ['nullable', 'string', 'same:editPassword', 'required_with:editPassword'],
        ], [
            'editFirstName.regex' => 'First name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'editLastName.regex' => 'Last name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'editMiddleName.regex' => 'Middle name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'editPhone.regex' => PhoneNumberRules::invalidMessage(),
            'editPassword.min' => 'Password must be at least 8 characters.',
            'editPasswordConfirmation.same' => 'Password confirmation does not match.',
            'editPasswordConfirmation.required_with' => 'Please confirm the new password.',
        ]);

        $resolvedNationality = $this->resolveNationalityFromEditForm();

        $patientRecordId = EncryptedId::decode($this->encryptedPatientId);

        try {
            // Tracked boundary debt: this path calls AdminPatientService directly instead of an Action.
            $this->service->updateIdentity((int) $user->id, new AdminUpdatePatientIdentityData(
                firstName: NameCasing::format($this->editFirstName) ?? $this->editFirstName,
                lastName: NameCasing::format($this->editLastName) ?? $this->editLastName,
                middleName: $this->editMiddleName !== '' ? NameCasing::format($this->editMiddleName) : null,
                dateOfBirth: $this->editDob !== '' ? $this->editDob : null,
                gender: $this->editGender !== '' ? $this->editGender : null,
                email: $this->editEmail !== '' ? $this->editEmail : null,
                phone: $this->editPhone !== '' ? $this->editPhone : null,
                nationality: $resolvedNationality !== '' ? $resolvedNationality : null,
                bloodType: $this->editBloodType !== '' ? $this->editBloodType : null,
                address: $this->editAddress !== '' ? $this->editAddress : null,
            ), $patientRecordId);
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === 'Email already in use by another account.') {
                $this->addError('editEmail', $exception->getMessage());

                return;
            }

            if ($exception->getMessage() === 'Phone already in use by another account.') {
                $this->addError('editPhone', $exception->getMessage());

                return;
            }

            throw $exception;
        }

        $newPassword = trim($this->editPassword);

        if ($newPassword !== '') {
            app(AdminResetUserPasswordAction::class)->execute($user, $newPassword);
        }

        $this->editingIdentity = false;
        $this->resetIdentityEditFields();

        Notification::make()
            ->title($newPassword !== '' ? 'Patient updated. Share the new password with the user directly.' : 'Patient identity updated')
            ->success()
            ->duration(3000)
            ->send();
    }

    public function cancelEditIdentity(): void
    {
        $this->editingIdentity = false;
        $this->resetIdentityEditFields();
        $this->resetValidation();
    }

    public function openEditGuardianModal(int $guardianPatientId): void
    {
        $patient = $this->resolveCurrentPatient();
        $this->authorize('update', $patient);

        $link = $this->service->listGuardianLinks((int) $patient->id)
            ->firstWhere('id', $guardianPatientId);

        if ($link === null || $link->guardianUser === null) {
            abort(404);
        }

        $guardian = $link->guardianUser;
        $this->editingGuardianPatientId = (int) $link->id;
        $this->editGuardianFirstName = (string) $guardian->first_name;
        $this->editGuardianLastName = (string) $guardian->last_name;
        $this->editGuardianPhone = (string) $guardian->phone;
        $this->editGuardianRelationship = (string) $link->relationship;
        $this->editingGuardianActivePatientCount = $guardian->dependentLinks()->active()->count();
        $this->editingGuardianHasClaimedAccount = $guardian->hasClaimedAccount();
        $this->showEditGuardianModal = true;
        $this->resetValidation();
    }

    public function cancelEditGuardianContact(): void
    {
        $this->showEditGuardianModal = false;
        $this->resetGuardianEditFields();
        $this->resetValidation();
    }

    public function saveGuardianContact(): void
    {
        if ($this->editingGuardianPatientId === null) {
            return;
        }

        $patient = $this->resolveCurrentPatient();
        $this->authorize('update', $patient);
        $this->editGuardianPhone = app(PhoneE164Normalizer::class)->format($this->editGuardianPhone) ?? '';

        $this->validate([
            'editGuardianFirstName' => PersonNameRules::required(),
            'editGuardianLastName' => PersonNameRules::required(),
            'editGuardianPhone' => PhoneNumberRules::required(),
            'editGuardianRelationship' => ['required', 'string', 'max:100'],
        ], [
            'editGuardianPhone.regex' => PhoneNumberRules::invalidMessage(),
        ]);

        try {
            app(UpdateGuardianContactAction::class)->execute(new AdminUpdateGuardianContactData(
                guardianPatientId: $this->editingGuardianPatientId,
                firstName: NameCasing::format($this->editGuardianFirstName) ?? $this->editGuardianFirstName,
                lastName: NameCasing::format($this->editGuardianLastName) ?? $this->editGuardianLastName,
                phone: $this->editGuardianPhone,
                relationship: trim($this->editGuardianRelationship),
            ), (int) $patient->id, (int) auth()->id());
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === 'This number is already used by another account.') {
                $this->addError('editGuardianPhone', $exception->getMessage());

                return;
            }

            throw $exception;
        }

        // Keep the visible activation form in sync in this Livewire response.
        // The activation context is recomputed on the following render, but its
        // phone input is independently hydrated state.
        $this->activationSendPhone = $this->editGuardianPhone;
        $this->showEditGuardianModal = false;
        $this->resetGuardianEditFields();

        Notification::make()->title('Guardian contact updated')->success()->duration(3000)->send();
    }

    public function sendActivationLink(): void
    {
        $patient = $this->resolvePatientForPortalActivation();
        $context = $this->portalActivationContext;

        if ($patient !== null && $context?->usesGuardianPhone && trim($this->activationSendPhone) !== trim($context->phone)) {
            $link = $this->service->listGuardianLinks((int) $patient->id)
                ->filter(fn ($candidate): bool => $candidate->isRevoked() === false)
                ->sortBy('created_at')
                ->first();

            if ($link === null || $link->guardianUser === null) {
                return;
            }

            $this->editingGuardianPatientId = (int) $link->id;
            $this->editGuardianFirstName = (string) $link->guardianUser->first_name;
            $this->editGuardianLastName = (string) $link->guardianUser->last_name;
            $this->editGuardianPhone = $this->activationSendPhone;
            $this->editGuardianRelationship = (string) $link->relationship;
            $this->saveGuardianContact();

            if ($this->getErrorBag()->has('editGuardianPhone')) {
                $this->addError('activationSendPhone', $this->getErrorBag()->first('editGuardianPhone'));

                return;
            }
        }

        $this->sendActivationLinkFromTrait();
    }

    public function openRemoveGuardianModal(int $guardianPatientId): void
    {
        abort_unless(auth()->user()?->role === \App\Domains\Users\Enums\UserRole::Admin, 403);

        $this->pendingRemoveGuardianPatientId = $guardianPatientId;
        $this->showRemoveGuardianModal = true;
    }

    public function cancelRemoveGuardianRelationship(): void
    {
        $this->showRemoveGuardianModal = false;
        $this->pendingRemoveGuardianPatientId = null;
    }

    public function confirmRemoveGuardianRelationship(): void
    {
        abort_unless(auth()->user()?->role === \App\Domains\Users\Enums\UserRole::Admin, 403);

        if ($this->pendingRemoveGuardianPatientId === null) {
            return;
        }

        $patientId = EncryptedId::decode($this->encryptedPatientId);
        $patient = Patient::query()->findOrFail($patientId);
        $this->authorize('update', $patient);

        app(RemoveGuardianRelationshipAction::class)->execute(new RemoveGuardianRelationshipData(
            guardianPatientId: $this->pendingRemoveGuardianPatientId,
            actorUserId: (int) auth()->id(),
        ));

        $this->showRemoveGuardianModal = false;
        $this->pendingRemoveGuardianPatientId = null;

        Notification::make()
            ->title('Guardian relationship removed')
            ->success()
            ->duration(3000)
            ->send();
    }

    protected function getViewData(): array
    {
        $patientId = $this->encryptedPatientId !== ''
            ? EncryptedId::decode($this->encryptedPatientId)
            : 0;

        $user = $patientId > 0 ? $this->service->find($patientId) : null;
        $contextPatient = $this->resolveContextPatient($user, $patientId);
        $firstPatient = $user?->patients->first();
        $statusPatient = $contextPatient ?? $firstPatient;

        $patientName = $user !== null
            ? trim(($user->first_name ?? '').' '.($user->last_name ?? ''))
            : '';
        $dob = $user?->date_of_birth;
        $createdAt = $statusPatient?->created_at;
        $createdByTherapist = $contextPatient?->therapist ?? $firstPatient?->therapist;
        $createdByName = $createdByTherapist !== null
            ? trim(($createdByTherapist->first_name ?? '').' '.($createdByTherapist->last_name ?? ''))
            : '';
        $therapistProfile = $contextPatient?->therapist?->therapistProfile;
        $discipline = $therapistProfile?->type?->value;

        $genderLabel = match (strtolower((string) ($user?->gender ?? ''))) {
            'male' => 'Male',
            'female' => 'Female',
            default => $user?->gender,
        };

        $portalBadge = $patientId > 0
            ? $this->patientPortalService->resolvePortalAccessBadge($patientId)
            : PortalAccessBadge::NotActivated;
        $activationContext = $patientId > 0
            ? $this->patientPortalService->activationContext($patientId)
            : null;

        $guardianLinks = $contextPatient !== null
            ? $this->service->listGuardianLinks((int) $contextPatient->id)
            : collect();

        $isAccountActive = (bool) ($user?->is_active);

        return array_merge([
            'user' => $user,
            'contextPatient' => $contextPatient,
            'patientId' => $patientId,
            'patient' => [
                'name' => $patientName !== '' ? $patientName : '—',
                'initials' => $this->userInitials($user),
                'file_no' => $contextPatient?->file_no ?? '—',
                'discipline' => $discipline,
                'status' => $isAccountActive ? 'Active' : 'Disabled',
                'is_active' => $isAccountActive,
                'date_of_birth' => $dob !== null ? $dob->format('M d, Y') : null,
                'age' => $dob !== null ? $dob->age : null,
                'gender' => $genderLabel ?? '—',
                'phone' => $user?->phone,
                'email' => $user?->email,
                'nationality' => $user?->nationality,
                'created_on' => $createdAt !== null ? $createdAt->format('M d, Y') : null,
            ],
            'account' => [
                'status' => $isAccountActive ? 'Active' : 'Disabled',
                'account_type' => 'Patient',
                'portal_access' => 'Not yet activated',
                'created_by' => $createdByName !== '' ? $createdByName : null,
                'created_on' => $createdAt !== null ? $createdAt->format('M d, Y') : null,
                'last_login_at' => $user?->last_login_at?->format('M j, Y · g:i A') ?? '—',
                'has_claimed_account' => $portalBadge === PortalAccessBadge::Active,
                'awaiting_first_login' => $portalBadge === PortalAccessBadge::AwaitingFirstLogin,
                'portal_pending' => $portalBadge === PortalAccessBadge::ActivationPending,
                'portal_enabled_at' => $user?->portal_enabled_at,
            ],
            'guardianLinks' => $guardianLinks,
        ], $this->portalActivationViewData());
    }

    private function setAccountActive(bool $active, string $toastTitle): void
    {
        if ($this->encryptedPatientId === '') {
            return;
        }

        $patientId = EncryptedId::decode($this->encryptedPatientId);
        $patient = Patient::query()->findOrFail($patientId);
        $this->authorize('update', $patient);

        $this->service->setActiveStatus($patientId, $active);

        $this->isAccountActive = $active;

        Notification::make()
            ->title($toastTitle)
            ->status($active ? 'success' : 'warning')
            ->duration(3000)
            ->send();
    }

    private function resolveUser(): ?User
    {
        if ($this->encryptedPatientId === '') {
            return null;
        }

        return $this->service->find(EncryptedId::decode($this->encryptedPatientId));
    }

    private function resolveCurrentPatient(): Patient
    {
        return Patient::query()->findOrFail(EncryptedId::decode($this->encryptedPatientId));
    }

    private function resolveContextPatient(?User $user, int $patientId): ?Patient
    {
        if ($user === null || $patientId <= 0) {
            return null;
        }

        return $user->patients->firstWhere('id', $patientId);
    }

    private function resetIdentityEditFields(): void
    {
        $this->editFirstName = '';
        $this->editLastName = '';
        $this->editMiddleName = '';
        $this->editDob = '';
        $this->editGender = '';
        $this->editEmail = '';
        $this->editPhone = '';
        $this->editNationality = '';
        $this->editNationalityOther = '';
        $this->editBloodType = '';
        $this->editAddress = '';
        $this->editPassword = '';
        $this->editPasswordConfirmation = '';
    }

    private function resetGuardianEditFields(): void
    {
        $this->editingGuardianPatientId = null;
        $this->editGuardianFirstName = '';
        $this->editGuardianLastName = '';
        $this->editGuardianPhone = '';
        $this->editGuardianRelationship = '';
        $this->editingGuardianActivePatientCount = 0;
        $this->editingGuardianHasClaimedAccount = false;
    }

    private function applyNationalityToEditForm(string $nationality): void
    {
        if ($nationality === '') {
            $this->editNationality = '';
            $this->editNationalityOther = '';

            return;
        }

        $this->editNationality = NationalityHelper::normalizeForStorage($nationality) ?? '';
        $this->editNationalityOther = '';
    }

    private function resolveNationalityFromEditForm(): string
    {
        return trim((string) (NationalityHelper::normalizeForStorage($this->editNationality) ?? ''));
    }

    private function formatGenderForEdit(?string $gender): string
    {
        return match (strtolower((string) $gender)) {
            'male' => 'male',
            'female' => 'female',
            default => '',
        };
    }

    private function userInitials(?User $user): string
    {
        if ($user === null) {
            return '—';
        }

        $first = mb_substr((string) ($user->first_name ?? ''), 0, 1);
        $last = mb_substr((string) ($user->last_name ?? ''), 0, 1);
        $initials = mb_strtoupper($first.$last);

        return $initials !== '' ? $initials : '—';
    }
}
