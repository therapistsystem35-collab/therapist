<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Actions\Patient\SetPatientAppointmentRemindersAction;
use App\Domains\Patients\Actions\TransferGuardianPortalAccessAction;
use App\Domains\Patients\DTO\Patient\SetPatientAppointmentRemindersData;
use App\Domains\Patients\DTO\TransferGuardianPortalAccessData;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

final class PatientPortalSettingsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $guardianLinks = GuardianPatient::query()
            ->active()
            ->where('guardian_user_id', (int) $user->id)
            ->with(['patient.user'])
            ->get()
            ->map(static function (GuardianPatient $link): array {
                $patient = $link->patient;

                return [
                    'guardian_patient_id' => EncryptedId::encode((int) $link->id),
                    'patient_id' => $patient ? EncryptedId::encode((int) $patient->id) : null,
                    'patient_name' => $patient?->user?->fullName() ?? 'Patient',
                    'can_transfer' => true,
                ];
            })
            ->values()
            ->all();

        $ownPatientRows = Patient::query()
            ->where('user_id', (int) $user->id)
            ->get(['id', 'appointment_reminders_enabled'])
            ->map(static fn (Patient $patient): array => [
                'patient_id' => EncryptedId::encode((int) $patient->id),
                'appointment_reminders_enabled' => (bool) $patient->appointment_reminders_enabled,
                'relationship' => 'self',
            ])
            ->values()
            ->all();

        $guardianPatientRows = GuardianPatient::query()
            ->active()
            ->where('guardian_user_id', (int) $user->id)
            ->with('patient:id,appointment_reminders_enabled')
            ->get()
            ->map(static function (GuardianPatient $link): ?array {
                $patient = $link->patient;
                if ($patient === null) {
                    return null;
                }

                return [
                    'patient_id' => EncryptedId::encode((int) $patient->id),
                    'appointment_reminders_enabled' => (bool) $patient->appointment_reminders_enabled,
                    'relationship' => 'guardian',
                ];
            })
            ->filter()
            ->values()
            ->all();

        return response()->json([
            'data' => [
                'guardian_links' => $guardianLinks,
                'reminder_targets' => [...$ownPatientRows, ...$guardianPatientRows],
            ],
        ]);
    }

    public function transferGuardian(
        Request $request,
        TransferGuardianPortalAccessAction $action,
    ): JsonResponse {
        $validated = $request->validate([
            'guardian_patient_id' => ['required', 'string'],
            'patient_phone' => ['required', 'string', 'max:40'],
        ]);

        $phone = app(PhoneE164Normalizer::class)->format((string) $validated['patient_phone'])
            ?? (string) $validated['patient_phone'];

        $action->execute(new TransferGuardianPortalAccessData(
            guardianPatientId: SpaEncryptedId::decodeOrAbort((string) $validated['guardian_patient_id']),
            actorUserId: (int) $request->user()->getAuthIdentifier(),
            patientPhone: $phone,
        ));

        return response()->json(['ok' => true]);
    }

    public function updateReminders(
        Request $request,
        SetPatientAppointmentRemindersAction $action,
    ): JsonResponse {
        $validated = $request->validate([
            'patient_id' => ['required', 'string'],
            'enabled' => ['required', 'boolean'],
        ]);

        $patientId = SpaEncryptedId::decodeOrAbort((string) $validated['patient_id']);
        $patient = Patient::query()->findOrFail($patientId);
        Gate::authorize('update', $patient);

        $action->execute(new SetPatientAppointmentRemindersData(
            patientId: $patientId,
            actorUserId: (int) $request->user()->getAuthIdentifier(),
            enabled: (bool) $validated['enabled'],
        ));

        return response()->json([
            'data' => [
                'patient_id' => EncryptedId::encode($patientId),
                'appointment_reminders_enabled' => (bool) $validated['enabled'],
            ],
        ]);
    }
}
