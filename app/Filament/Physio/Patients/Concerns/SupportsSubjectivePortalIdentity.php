<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Patients\DTO\Patient\UpdateSharedPatientIdentityData;
use App\Domains\Patients\Requests\UpdatePhysioPatientProfileRules;
use App\Domains\Patients\Services\PatientIdentityService;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\UserCredentialGuard;
use Illuminate\Validation\ValidationException;

/**
 * Portal identity lock helpers + payload/validation for overview saves.
 *
 * Used by {@see ManagesSubjectiveOverview}.
 */
trait SupportsSubjectivePortalIdentity
{
    public function canTherapistEditIdentityField(string $field): bool
    {
        if (auth()->user()?->isAdmin()) {
            return in_array($field, PatientIdentityService::SHARED_IDENTITY_FIELDS, true);
        }

        $user = $this->patient?->user;

        if ($user === null) {
            return false;
        }

        return app(PatientIdentityService::class)->canTherapistEditIdentityField($user, $field);
    }

    public function therapistIdentityFieldLockNotice(string $field): ?string
    {
        $user = $this->patient?->user;

        if ($user === null) {
            return null;
        }

        return app(PatientIdentityService::class)->therapistIdentityFieldLockNotice($user, $field);
    }

    public function getHasEditablePortalIdentityFieldsProperty(): bool
    {
        foreach (PatientIdentityService::SHARED_IDENTITY_FIELDS as $field) {
            if ($this->canTherapistEditIdentityField($field)) {
                return true;
            }
        }

        return false;
    }

    public function getPortalIdentitySectionLockNoticeProperty(): ?string
    {
        $user = $this->patient?->user;

        if ($user === null) {
            return null;
        }

        $hasLockedField = false;

        foreach (PatientIdentityService::SHARED_IDENTITY_FIELDS as $field) {
            if ($this->therapistIdentityFieldLockNotice($field) !== null) {
                $hasLockedField = true;

                break;
            }
        }

        if (! $hasLockedField) {
            return null;
        }

        if (! $this->hasEditablePortalIdentityFields) {
            return 'Already set — only the patient or an admin can change this.';
        }

        return 'Filled fields are locked. Blank fields below can still be edited.';
    }

    private function mapSharedIdentityValidationErrors(ValidationException $exception): void
    {
        foreach ($exception->errors() as $field => $messages) {
            $formKey = match ($field) {
                'phone' => 'profileForm.phone',
                'email' => 'profileForm.email',
                'first_name' => 'profileForm.first_name',
                'last_name' => 'profileForm.last_name',
                'middle_name' => 'profileForm.middle_name',
                'date_of_birth' => 'profileForm.date_of_birth',
                'gender' => 'profileForm.gender',
                default => 'profileForm.'.$field,
            };

            $this->addError($formKey, $messages[0] ?? 'Invalid value.');
        }
    }

    private function buildPortalIdentitySaveData(User $user): UpdateSharedPatientIdentityData
    {
        $nationality = $this->resolvedNationalityForSave();

        return new UpdateSharedPatientIdentityData(
            firstName: $this->portalFieldPayload($user, 'first_name', (string) ($this->profileForm_first_name ?? '')),
            lastName: $this->portalFieldPayload($user, 'last_name', (string) ($this->profileForm_last_name ?? '')),
            middleName: $this->portalFieldPayload($user, 'middle_name', (string) ($this->profileForm_middle_name ?? '')),
            dateOfBirth: $this->portalFieldPayload($user, 'date_of_birth', (string) ($this->profileForm_date_of_birth ?? '')),
            gender: $this->portalFieldPayload($user, 'gender', strtolower((string) ($this->profileForm_gender ?? ''))),
            phone: $this->portalFieldPayload($user, 'phone', (string) ($this->profileForm_phone ?? '')),
            email: $this->portalFieldPayload($user, 'email', (string) ($this->profileForm_email ?? '')),
            nationality: $this->portalFieldPayload($user, 'nationality', $nationality),
            bloodType: $this->portalFieldPayload($user, 'blood_type', (string) ($this->form_blood_type ?? '')),
            address: $this->portalFieldPayload($user, 'address', (string) ($this->profileForm_address ?? '')),
        );
    }

    private function portalFieldPayload(User $user, string $field, string $submitted): ?string
    {
        if (! $this->canTherapistEditIdentityField($field)) {
            return null;
        }

        return $this->portalFieldWouldChange($user, $field, $submitted)
            ? $submitted
            : null;
    }

    private function portalFieldWouldChange(User $user, string $field, string $submitted): bool
    {
        $original = match ($field) {
            'date_of_birth' => $user->date_of_birth?->format('Y-m-d') ?? '',
            'nationality' => (string) ($user->nationality ?? ''),
            default => (string) ($user->{$field} ?? ''),
        };

        if ($field === 'nationality') {
            $submitted = $this->resolvedNationalityForSave();
        }

        return $this->sharedFieldChanged($original !== '' ? $original : null, $submitted);
    }

    private function assertNoLockedPortalIdentitySubmission(User $user): void
    {
        $submittedByField = [
            'first_name' => (string) ($this->profileForm_first_name ?? ''),
            'last_name' => (string) ($this->profileForm_last_name ?? ''),
            'middle_name' => (string) ($this->profileForm_middle_name ?? ''),
            'date_of_birth' => (string) ($this->profileForm_date_of_birth ?? ''),
            'gender' => strtolower((string) ($this->profileForm_gender ?? '')),
            'phone' => (string) ($this->profileForm_phone ?? ''),
            'email' => (string) ($this->profileForm_email ?? ''),
            'nationality' => $this->resolvedNationalityForSave(),
            'blood_type' => (string) ($this->form_blood_type ?? ''),
            'address' => (string) ($this->profileForm_address ?? ''),
        ];

        foreach (PatientIdentityService::SHARED_IDENTITY_FIELDS as $field) {
            if (! $this->portalFieldWouldChange($user, $field, $submittedByField[$field])) {
                continue;
            }

            if (! $this->canTherapistEditIdentityField($field)) {
                abort(403);
            }
        }
    }

    private function resolvedNationalityForSave(): string
    {
        $nationality = $this->profileForm_nationality ?? '';

        if ($nationality === 'Other') {
            return trim($this->profileForm_nationality_other);
        }

        return trim((string) $nationality);
    }

    private function portalIdentityDataIsEmpty(UpdateSharedPatientIdentityData $data): bool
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

    private function patientHasLinkedGuardian(): bool
    {
        return $this->guardianLinks->isNotEmpty();
    }

    /**
     * Validate only identity fields included in this save payload.
     * Unchanged blank editable fields must not block a partial overview save.
     *
     * @return array<string, array<int, mixed>>
     */
    private function portalIdentityValidationRules(
        User $user,
        bool $phoneRequired = true,
        ?UpdateSharedPatientIdentityData $changing = null,
    ): array {
        $allRules = array_merge(
            UpdatePhysioPatientProfileRules::userIdentityRules($phoneRequired),
            UpdatePhysioPatientProfileRules::portalPatientIdentityRules(),
        );

        $changingFields = $changing !== null
            ? $this->portalIdentityChangingFields($changing)
            : null;

        $rules = [];

        foreach ($allRules as $key => $rule) {
            $field = match ($key) {
                'profileForm.first_name' => 'first_name',
                'profileForm.middle_name' => 'middle_name',
                'profileForm.last_name' => 'last_name',
                'profileForm.date_of_birth' => 'date_of_birth',
                'profileForm.gender' => 'gender',
                'profileForm.phone' => 'phone',
                'profileForm.email' => 'email',
                'profileForm.nationality' => 'nationality',
                'profileForm.nationality_other' => 'nationality',
                'profileForm.address' => 'address',
                'form_blood_type' => 'blood_type',
                default => null,
            };

            if ($field === null || ! $this->canTherapistEditIdentityField($field)) {
                continue;
            }

            if ($changingFields !== null && ! in_array($field, $changingFields, true)) {
                continue;
            }

            $rules[$key] = $rule;
        }

        if (
            $this->canTherapistEditIdentityField('email')
            && ($changingFields === null || in_array('email', $changingFields, true))
        ) {
            $rules['profileForm.email'] = [
                'nullable',
                'email:rfc',
                'max:255',
                UserCredentialGuard::uniqueEmailRule((int) $user->id),
            ];
        }

        return $rules;
    }

    /**
     * @return list<string>
     */
    private function portalIdentityChangingFields(UpdateSharedPatientIdentityData $data): array
    {
        $fields = [];

        if ($data->firstName !== null) {
            $fields[] = 'first_name';
        }
        if ($data->lastName !== null) {
            $fields[] = 'last_name';
        }
        if ($data->middleName !== null) {
            $fields[] = 'middle_name';
        }
        if ($data->dateOfBirth !== null) {
            $fields[] = 'date_of_birth';
        }
        if ($data->gender !== null) {
            $fields[] = 'gender';
        }
        if ($data->phone !== null) {
            $fields[] = 'phone';
        }
        if ($data->email !== null) {
            $fields[] = 'email';
        }
        if ($data->nationality !== null) {
            $fields[] = 'nationality';
        }
        if ($data->bloodType !== null) {
            $fields[] = 'blood_type';
        }
        if ($data->address !== null) {
            $fields[] = 'address';
        }

        return $fields;
    }

    private function sharedFieldChanged(?string $original, string $submitted): bool
    {
        return trim((string) ($original ?? '')) !== trim($submitted);
    }

}
