<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Core\Support\EncryptedId;
use App\Domains\PatientPortal\Requests\PatientPortalRules;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\Patients\Actions\Patient\SetPatientAppointmentRemindersAction;
use App\Domains\Patients\Actions\TransferGuardianPortalAccessAction;
use App\Domains\Patients\Actions\UpdateSharedPatientIdentityAction;
use App\Domains\Patients\DTO\Patient\SetPatientAppointmentRemindersData;
use App\Domains\Patients\DTO\TransferGuardianPortalAccessData;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Requests\UpdatePhysioPatientProfileRules;
use App\Domains\Patients\Services\PatientIdentityService;
use App\Domains\Patients\Support\PortalIdentityChanges;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Http\Controllers\Api\Patient\Support\PatientRecords;
use App\Http\Data\Patient\Portal\PatientProfileViewData;
use App\Http\Resources\MutationResultResource;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Patient profile. Authorize, validate, then the existing actions.
 * Only fields that differ from the user row are passed to UpdateSharedPatientIdentityAction.
 * A save answers the refreshed profile with `status` (saved / no_changes / needs_phone_transfer),
 * `otherFieldsSaved` and `phoneTransfer` next to `data`.
 */
final class PatientProfileController
{
    public function __construct(
        private readonly PatientPortalService $portal,
        private readonly PhoneE164Normalizer $phones,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $viewer = PatientRecords::viewer();
        $visible = $this->visible($viewer);
        $selected = $this->selected($visible, $request->query('patientId'), required: false);

        return new JsonResponse(['data' => $this->profile($viewer, $visible, $selected)]);
    }

    public function update(Request $request, string $patient, UpdateSharedPatientIdentityAction $identities, PatientIdentityService $identityService): JsonResponse
    {
        $viewer = PatientRecords::viewer();
        $visible = $this->visible($viewer);
        $selected = $this->selected($visible, $patient, required: true);
        $targetUser = $selected?->user;

        if ($selected === null || $targetUser === null) {
            abort(404);
        }

        Gate::authorize('update', $selected);

        $isGuardian = (int) $targetUser->id !== (int) $viewer->id;
        $request->merge([
            'phone' => $this->phones->formatOrBlank(is_string($request->input('phone')) ? $request->input('phone') : null) ?? '',
        ]);
        $validated = $request->validate(
            UpdatePhysioPatientProfileRules::patientPortalRules((int) $targetUser->id, ! $isGuardian),
            UpdatePhysioPatientProfileRules::patientPortalMessages(),
        );

        $identity = PortalIdentityChanges::between($targetUser, $validated);

        if (PortalIdentityChanges::isEmpty($identity)) {
            return $this->saved($this->profile($viewer, $visible, $selected), 'no_changes', false, null);
        }

        $oldPhone = trim((string) ($targetUser->phone ?? ''));
        $submittedPhone = trim((string) ($validated['phone'] ?? ''));
        $needsPhoneTransfer = $identity->phone !== null
            && $identityService->requiresGuardianPhoneTransferConfirmation(
                $targetUser,
                (int) $viewer->id,
                $oldPhone !== '' ? $oldPhone : null,
                $submittedPhone !== '' ? $submittedPhone : null,
            );

        $toSave = $needsPhoneTransfer ? PortalIdentityChanges::withoutPhone($identity) : $identity;
        $otherFieldsSaved = ! PortalIdentityChanges::isEmpty($toSave);

        if ($otherFieldsSaved) {
            $identities->execute((int) $targetUser->id, $toSave, (int) $viewer->id, UserRole::Patient->value);
        }

        $visible = $this->visible($viewer);
        $selected = $visible->firstWhere('id', $selected->id) ?? $selected;

        if ($needsPhoneTransfer) {
            return $this->saved(
                $this->profile($viewer, $visible, $selected, formPhone: $submittedPhone),
                'needs_phone_transfer',
                $otherFieldsSaved,
                ['old' => trim((string) ($viewer->phone ?? '')), 'new' => $submittedPhone],
            );
        }

        return $this->saved($this->profile($viewer, $visible, $selected), 'saved', true, null);
    }

    public function reminders(Request $request, string $patient, SetPatientAppointmentRemindersAction $reminders): JsonResponse
    {
        $viewer = PatientRecords::viewer();
        $selected = $this->selected($this->visible($viewer), $patient, required: true);
        abort_if($selected === null, 404);

        $validated = $request->validate(PatientPortalRules::reminders());

        try {
            $reminders->execute(new SetPatientAppointmentRemindersData((int) $selected->id, (int) $viewer->id, (bool) $validated['enabled']));
        } catch (AuthorizationException) {
            abort(403);
        }

        return MutationResultResource::of(['enabled' => (bool) $validated['enabled']]);
    }

    public function transfer(Request $request, string $patient, TransferGuardianPortalAccessAction $transfer): JsonResponse
    {
        $viewer = PatientRecords::viewer();
        $selected = $this->selected($this->visible($viewer), $patient, required: true);
        abort_if($selected === null, 404);

        Gate::authorize('update', $selected);

        $link = $this->guardianLink($viewer, $selected);
        $phone = $this->phones->formatOrBlank($request->string('phone')->toString()) ?? '';

        abort_unless($link !== null && PatientProfileViewData::canEndGuardianAccess(true, $link, $phone), 403);

        $transfer->execute(new TransferGuardianPortalAccessData(
            guardianPatientId: (int) $link->id,
            actorUserId: (int) $viewer->id,
            patientPhone: $phone,
        ));

        return MutationResultResource::updated();
    }

    /**
     * @return Collection<int, Patient>
     */
    private function visible(User $viewer): Collection
    {
        return $this->portal->listVisiblePatientsForViewer((int) $viewer->id);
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

    private function guardianLink(User $viewer, ?Patient $selected): ?GuardianPatient
    {
        if ($selected === null || (int) $selected->user_id === (int) $viewer->id) {
            return null;
        }

        return $this->portal->findActiveGuardianLink((int) $viewer->id, (int) $selected->id);
    }

    /**
     * @param  Collection<int, Patient>  $visible
     */
    private function profile(User $viewer, Collection $visible, ?Patient $selected, ?string $formPhone = null): PatientProfileViewData
    {
        return PatientProfileViewData::forViewer($visible, $viewer, $selected, $this->guardianLink($viewer, $selected), request(), $formPhone);
    }

    /**
     * @param  array{old: string, new: string}|null  $transfer
     */
    private function saved(PatientProfileViewData $profile, string $status, bool $otherFieldsSaved, ?array $transfer): JsonResponse
    {
        return new JsonResponse([
            'data' => $profile,
            'status' => $status,
            'otherFieldsSaved' => $otherFieldsSaved,
            'phoneTransfer' => $transfer,
        ]);
    }
}
