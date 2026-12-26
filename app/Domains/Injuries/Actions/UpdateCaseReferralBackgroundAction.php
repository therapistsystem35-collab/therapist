<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Logging\LogRedactor;
use App\Domains\Injuries\DTO\UpdateCaseReferralBackgroundData;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Users\Support\NameCasing;

final class UpdateCaseReferralBackgroundAction
{
    public function __construct(
        private readonly InjuryService $injuryService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(Injury $injury, UpdateCaseReferralBackgroundData $data, ?int $actorUserId = null): Injury
    {
        $referredByDr = $data->referredByDr;

        if ($referredByDr !== $injury->referred_by_dr) {
            $referredByDr = NameCasing::format($referredByDr);
        }

        $data = new UpdateCaseReferralBackgroundData(
            referredByDr: $referredByDr,
            dateOfReferral: $data->dateOfReferral,
            chiefComplaint: $data->chiefComplaint,
            pastMedicalHistory: $data->pastMedicalHistory,
            generalHealthStatus: $data->generalHealthStatus,
            activitiesPersonal: $data->activitiesPersonal,
            activitiesWork: $data->activitiesWork,
            activitiesLeisure: $data->activitiesLeisure,
            activitiesDevices: $data->activitiesDevices,
            referralDiagnosis: $data->referralDiagnosis,
            familyHistory: $data->familyHistory,
            referralMedication: $data->referralMedication,
        );

        $before = [
            'referred_by_dr' => $injury->referred_by_dr,
            'date_of_referral' => $injury->date_of_referral?->format('Y-m-d'),
            'chief_complaint' => $injury->chief_complaint,
            'past_medical_history' => $injury->past_medical_history,
            'general_health_status' => $injury->general_health_status,
            'activities_personal' => $injury->activities_personal,
            'activities_work' => $injury->activities_work,
            'activities_leisure' => $injury->activities_leisure,
            'activities_devices' => $injury->activities_devices,
            'referral_diagnosis' => $injury->referral_diagnosis,
            'family_history' => $injury->family_history,
            'referral_medication' => $injury->referral_medication,
        ];

        $updated = $this->injuryService->updateReferralBackground($injury, $data);

        $after = [
            'referred_by_dr' => $updated->referred_by_dr,
            'date_of_referral' => $updated->date_of_referral?->format('Y-m-d'),
            'chief_complaint' => $updated->chief_complaint,
            'past_medical_history' => $updated->past_medical_history,
            'general_health_status' => $updated->general_health_status,
            'activities_personal' => $updated->activities_personal,
            'activities_work' => $updated->activities_work,
            'activities_leisure' => $updated->activities_leisure,
            'activities_devices' => $updated->activities_devices,
            'referral_diagnosis' => $updated->referral_diagnosis,
            'family_history' => $updated->family_history,
            'referral_medication' => $updated->referral_medication,
        ];

        $changedFields = collect(array_keys($after))
            ->filter(static fn (string $field): bool => $before[$field] !== $after[$field])
            ->values()
            ->all();

        $this->auditLogService->log(
            AuditAction::InjuryReferralBackgroundUpdated,
            $updated,
            $actorUserId,
            [
                'changed_fields' => $changedFields,
                'previously_filled_fields' => $this->filledFieldNames($before),
            ],
            [
                'changed_fields' => $changedFields,
                'filled_fields' => $this->filledFieldNames($after),
                'masked_summary' => $this->maskedSummary($after),
            ],
        );

        return $updated;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return list<string>
     */
    private function filledFieldNames(array $values): array
    {
        return collect($values)
            ->filter(static function (mixed $value): bool {
                if ($value === null) {
                    return false;
                }

                return ! (is_string($value) && trim($value) === '');
            })
            ->keys()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    private function maskedSummary(array $values): array
    {
        $summary = [];

        foreach ($values as $field => $value) {
            if ($value === null) {
                continue;
            }

            if (! is_string($value)) {
                $summary[$field] = (string) $value;

                continue;
            }

            $trimmed = trim($value);

            if ($trimmed === '') {
                continue;
            }

            $summary[$field] = LogRedactor::maskSensitiveSubstrings($trimmed);
        }

        return $summary;
    }
}
