<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\PatientProfile;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Support\CaseBodyAreas;
use App\Domains\PatientPortal\DTO\PatientActivationFlagsData;
use App\Domains\Patients\Actions\Patient\SetPatientAppointmentRemindersAction;
use App\Domains\Patients\Models\Patient;
use App\Http\Resources\Shared\Patients\PatientHeaderResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The physio patient profile (F8): header, information card, record folders and the case table.
 *
 * @mixin Patient
 */
final class PatientProfileResource extends JsonResource
{
    /**
     * @param  Collection<int, Injury>  $cases  InjuryService::listForPatientProfile()
     */
    public function __construct(
        Patient $patient,
        private readonly Collection $cases,
        private readonly ?AppointmentSchedule $nextAppointment,
        private readonly int $healthRecords,
        private readonly bool $canRemove,
        private readonly PatientActivationFlagsData $activation,
    ) {
        parent::__construct($patient);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Patient $patient */
        $patient = $this->resource;
        $account = $patient->user;
        $id = EncryptedId::encode((int) $patient->id);
        $cases = $this->cases
            ->map(static fn (Injury $case): array => (new PatientProfileCaseResource($case, $id))->resolve($request))
            ->all();

        return [
            'patient_id' => $id,
            ...(new PatientHeaderResource($account, $this->cases, $this->nextAppointment))->resolve($request),
            'file_no' => $patient->file_no,
            'reminders_enabled' => (bool) ($patient->appointment_reminders_enabled ?? true),
            'reminders_locked_by' => $this->remindersLockedBy($patient),
            'can_remove' => $this->canRemove,
            'activation' => [
                'can_send' => $this->activation->canSend,
                'can_resend' => $this->activation->canResend,
                'phone' => $this->activation->phone,
            ],
            'phone' => $account?->phone,
            'email' => filled($account?->email) ? (string) $account->email : null,
            'folders' => [
                [
                    'key' => 'subjective',
                    'href' => '/physio-dashboard/patients/subjective-info?patient_id='.$id,
                    'title' => 'Subjective Info',
                    'count' => 'Intake forms',
                    'filled' => true,
                    'desc' => 'Overview and dymographic',
                ],
                [
                    'key' => 'medical',
                    'href' => '/physio-dashboard/patients/medical-history?patient_id='.$id,
                    'title' => 'Health Profile',
                    'count' => $this->healthRecords > 0
                        ? $this->healthRecords.' '.($this->healthRecords === 1 ? 'record' : 'records')
                        : 'Not filled',
                    'filled' => $this->healthRecords > 0,
                    'desc' => 'Conditions, rehab, surgery, files',
                ],
            ],
            'links' => [
                'appointments' => '/physio-dashboard/patients/appointments?patient_id='.$id,
                'patients' => '/physio-dashboard/patients',
            ],
            'cases' => $cases,
            'body_areas' => CaseBodyAreas::values(),
        ];
    }

    /** Who turned reminders off when only they may turn them back on. */
    private function remindersLockedBy(Patient $patient): ?string
    {
        if ((bool) ($patient->appointment_reminders_enabled ?? true)) {
            return null;
        }

        $by = (string) $patient->appointment_reminders_disabled_by;

        return in_array($by, [
            SetPatientAppointmentRemindersAction::SOURCE_PATIENT,
            SetPatientAppointmentRemindersAction::SOURCE_GUARDIAN,
        ], true) ? $by : null;
    }
}
