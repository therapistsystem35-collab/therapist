<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Core\Support\EncryptedId;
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
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\PhoneNumberRules;
use DateTimeInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Patient profile (Filament Patient/Pages/Profile). Authorize, validate, then the existing actions.
 * Only fields that differ from the user row are passed to UpdateSharedPatientIdentityAction.
 */
final class PatientProfileController
{
    public function show(Request $request, PatientPortalService $portal): JsonResponse
    {
        $viewer = $this->viewer($request);
        $visible = $this->visible($portal, $viewer);
        $selected = $this->selected($visible, $request->query('patientId'), required: false);

        return response()->json([
            'data' => PatientProfilePayload::make($viewer, $visible, $selected, $this->guardianLink($portal, $viewer, $selected)),
        ]);
    }

    public function update(Request $request, string $patient, PatientPortalService $portal): JsonResponse
    {
        $viewer = $this->viewer($request);
        $visible = $this->visible($portal, $viewer);
        $selected = $this->selected($visible, $patient, required: true);
        $targetUser = $selected?->user;

        if ($selected === null || $targetUser === null) {
            abort(404);
        }

        Gate::authorize('update', $selected);

        $isGuardian = (int) $targetUser->id !== (int) $viewer->id;
        $input = $request->all();
        $input['phone'] = app(PhoneE164Normalizer::class)->formatOrBlank(
            is_string($input['phone'] ?? null) ? $input['phone'] : null,
        ) ?? '';

        $validated = validator(
            $input,
            array_merge(
                UpdatePhysioPatientProfileRules::patientPortalIdentityRules((int) $targetUser->id, ! $isGuardian),
                UpdatePhysioPatientProfileRules::patientPortalContactRules(),
            ),
            ['phone.regex' => PhoneNumberRules::invalidMessage()],
        )->validate();

        $identity = $this->changedIdentity($targetUser, $validated);

        if ($this->identityIsEmpty($identity)) {
            return $this->saved($viewer, $visible, $selected, $portal, 'no_changes', false, null);
        }

        $oldPhone = trim((string) ($targetUser->phone ?? ''));
        $submittedPhone = trim((string) ($validated['phone'] ?? ''));
        $needsPhoneTransfer = $identity->phone !== null
            && app(PatientIdentityService::class)->requiresGuardianPhoneTransferConfirmation(
                $targetUser,
                (int) $viewer->id,
                $oldPhone !== '' ? $oldPhone : null,
                $submittedPhone !== '' ? $submittedPhone : null,
            );

        $toSave = $needsPhoneTransfer ? $this->withoutPhone($identity) : $identity;
        $otherFieldsSaved = ! $this->identityIsEmpty($toSave);

        if ($otherFieldsSaved) {
            app(UpdateSharedPatientIdentityAction::class)->execute(
                (int) $targetUser->id,
                $toSave,
                (int) $viewer->id,
                UserRole::Patient->value,
            );
        }

        $visible = $this->visible($portal, $viewer);
        $selected = $visible->firstWhere('id', $selected->id) ?? $selected;
        $payload = PatientProfilePayload::make($viewer, $visible, $selected, $this->guardianLink($portal, $viewer, $selected));

        if ($needsPhoneTransfer) {
            $payload['form']['phone'] = $submittedPhone;

            return response()->json([
                'status' => 'needs_phone_transfer',
                'otherFieldsSaved' => $otherFieldsSaved,
                'phoneTransfer' => [
                    'old' => trim((string) ($viewer->phone ?? '')),
                    'new' => $submittedPhone,
                ],
                'data' => $payload,
            ]);
        }

        return response()->json([
            'status' => 'saved',
            'otherFieldsSaved' => true,
            'phoneTransfer' => null,
            'data' => $payload,
        ]);
    }

    public function reminders(Request $request, string $patient, PatientPortalService $portal): JsonResponse
    {
        $viewer = $this->viewer($request);
        $selected = $this->selected($this->visible($portal, $viewer), $patient, required: true);
        abort_if($selected === null, 404);

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);

        try {
            app(SetPatientAppointmentRemindersAction::class)->execute(
                new SetPatientAppointmentRemindersData((int) $selected->id, (int) $viewer->id, (bool) $validated['enabled']),
            );
        } catch (AuthorizationException) {
            abort(403);
        }

        return response()->json(['data' => ['enabled' => (bool) $validated['enabled']]]);
    }

    public function transfer(Request $request, string $patient, PatientPortalService $portal): JsonResponse
    {
        $viewer = $this->viewer($request);
        $selected = $this->selected($this->visible($portal, $viewer), $patient, required: true);
        abort_if($selected === null, 404);

        Gate::authorize('update', $selected);

        $link = $this->guardianLink($portal, $viewer, $selected);
        $phone = app(PhoneE164Normalizer::class)->formatOrBlank($request->string('phone')->toString()) ?? '';

        abort_unless($link !== null && PatientProfilePayload::canEndGuardianAccess(true, $link, $phone), 403);

        app(TransferGuardianPortalAccessAction::class)->execute(new TransferGuardianPortalAccessData(
            guardianPatientId: (int) $link->id,
            actorUserId: (int) $viewer->id,
            patientPhone: $phone,
        ));

        return response()->json(null, 204);
    }

    private function viewer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPatient(), 403);

        return $user;
    }

    /**
     * @return Collection<int, Patient>
     */
    private function visible(PatientPortalService $portal, User $viewer): Collection
    {
        return $portal->listVisiblePatientsForViewer((int) $viewer->id);
    }

    /**
     * @param  Collection<int, Patient>  $visible
     */
    private function selected(Collection $visible, mixed $encrypted, bool $required): ?Patient
    {
        if ($encrypted === null || $encrypted === '') {
            return $required ? abort(404) : $visible->first();
        }

        if (! is_string($encrypted)) {
            abort(404);
        }

        $patient = $visible->firstWhere('id', EncryptedId::decode($encrypted));
        abort_if($patient === null, 404);
        $patient->loadMissing('user');

        return $patient;
    }

    private function guardianLink(PatientPortalService $portal, User $viewer, ?Patient $selected): ?GuardianPatient
    {
        if ($selected === null || (int) $selected->user_id === (int) $viewer->id) {
            return null;
        }

        return $portal->findActiveGuardianLink((int) $viewer->id, (int) $selected->id);
    }

    /**
     * @param  Collection<int, Patient>  $visible
     * @param  array{old: string, new: string}|null  $transfer
     */
    private function saved(
        User $viewer,
        Collection $visible,
        ?Patient $selected,
        PatientPortalService $portal,
        string $status,
        bool $otherFieldsSaved,
        ?array $transfer,
    ): JsonResponse {
        return response()->json([
            'status' => $status,
            'otherFieldsSaved' => $otherFieldsSaved,
            'phoneTransfer' => $transfer,
            'data' => PatientProfilePayload::make($viewer, $visible, $selected, $this->guardianLink($portal, $viewer, $selected)),
        ]);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function changedIdentity(User $user, array $input): UpdateSharedPatientIdentityData
    {
        $first = (string) ($input['firstName'] ?? '');
        $last = (string) ($input['lastName'] ?? '');
        $middle = (string) ($input['middleName'] ?? '');
        $dob = (string) ($input['dateOfBirth'] ?? '');
        $gender = (string) ($input['gender'] ?? '');
        $phone = (string) ($input['phone'] ?? '');
        $email = (string) ($input['email'] ?? '');
        $blood = (string) ($input['bloodType'] ?? '');
        $address = (string) ($input['address'] ?? '');
        $nationality = $this->resolvedNationality($input['nationality'] ?? null);

        return new UpdateSharedPatientIdentityData(
            firstName: $this->changed($user->first_name, $first) ? $first : null,
            lastName: $this->changed($user->last_name, $last) ? $last : null,
            middleName: $this->changed($user->middle_name, $middle) ? $middle : null,
            dateOfBirth: $this->dateChanged($user->date_of_birth, $dob) ? $dob : null,
            gender: $this->changed($user->gender, $gender) ? $gender : null,
            phone: $this->changed($user->phone, $phone) ? $phone : null,
            email: $this->changed($user->email, $email) ? $email : null,
            nationality: $this->changed($user->nationality, $nationality ?? '') ? $nationality : null,
            bloodType: $this->changed($user->blood_type, $blood) ? $blood : null,
            address: $this->changed($user->address, $address) ? $address : null,
        );
    }

    private function withoutPhone(UpdateSharedPatientIdentityData $data): UpdateSharedPatientIdentityData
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

    private function identityIsEmpty(UpdateSharedPatientIdentityData $data): bool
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

    private function resolvedNationality(mixed $value): ?string
    {
        $preset = trim((string) ($value ?? ''));

        if ($preset === '') {
            return null;
        }

        return NationalityHelper::normalizeForStorage($preset);
    }

    private function changed(mixed $original, string $submitted): bool
    {
        return trim((string) ($original ?? '')) !== trim($submitted);
    }

    private function dateChanged(mixed $original, string $submitted): bool
    {
        $formatted = $original instanceof DateTimeInterface ? $original->format('Y-m-d') : trim((string) ($original ?? ''));

        return $formatted !== trim($submitted);
    }
}
