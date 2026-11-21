<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Services;

use App\Domains\Injuries\Actions\UpdateCaseReferralBackgroundAction;
use App\Domains\Injuries\DTO\UpdateCaseReferralBackgroundData;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;

final class CaseReferralBackfillService
{
    private const REPORT_DIR = 'app/reports/case-referral-backfill';

    public function __construct(
        private readonly UpdateCaseReferralBackgroundAction $updateCaseReferralBackgroundAction,
    ) {}

    /**
     * Legacy patient column => case column. Every case of the patient receives
     * the patient value for each case column that is still blank; non-blank
     * case values are never overwritten, so the run is idempotent.
     *
     * @var array<string, string>
     */
    private const FIELD_MAP = [
        'referred_by_dr' => 'reffered_by',
        'date_of_referral' => 'referred_date',
        'chief_complaint' => 'note',
        'past_medical_history' => 'pmh',
        'general_health_status' => 'general_health_status',
        'referral_diagnosis' => 'diagnosis',
        'family_history' => 'family_history',
        'referral_medication' => 'referral_medication',
        'activities_personal' => 'activities_personal',
        'activities_work' => 'activities_work',
        'activities_leisure' => 'activities_leisure',
        'activities_devices' => 'activities_devices',
    ];

    public function run(bool $dryRun = true): array
    {
        $report = [
            'ran_at' => now()->toIso8601String(),
            'dry_run' => $dryRun,
            'processed_patients' => 0,
            'backfilled_cases' => 0,
            'flagged_cases' => 0,
            'skipped_patients' => 0,
            'unchanged_cases' => 0,
            'report_path' => null,
            'details' => [
                'backfilled' => [],
                'flagged_for_manual_review' => [],
                'skipped' => [],
                'unchanged' => [],
            ],
        ];

        Patient::query()
            ->with(['injuries' => static fn ($query) => $query->orderByDesc('created_at')->orderByDesc('id')])
            ->orderBy('id')
            ->chunkById(100, function ($patients) use (&$report, $dryRun): void {
                foreach ($patients as $patient) {
                    $report['processed_patients']++;

                    $source = $this->sourceData($patient);

                    if ($source === null) {
                        $report['skipped_patients']++;
                        $report['details']['skipped'][] = [
                            'patient_id' => (int) $patient->id,
                            'reason' => 'No source referral/activity data on patient record.',
                        ];

                        continue;
                    }

                    $cases = $patient->injuries->values();

                    if ($cases->isEmpty()) {
                        $report['skipped_patients']++;
                        $report['details']['skipped'][] = [
                            'patient_id' => (int) $patient->id,
                            'reason' => 'Patient has no cases.',
                        ];

                        continue;
                    }

                    /** @var Injury $case */
                    foreach ($cases as $case) {
                        $this->backfillCase($patient, $case, $source, $dryRun, $report);
                    }
                }
            });

        $report['report_path'] = $this->writeReport($report, $dryRun);

        return $report;
    }

    /**
     * @param  array<string, ?string>  $source
     * @param  array<string, mixed>  $report
     */
    private function backfillCase(Patient $patient, Injury $case, array $source, bool $dryRun, array &$report): void
    {
        $state = $this->targetState($case);

        $fillFields = [];
        $conflictingFields = [];

        foreach ($source as $field => $sourceValue) {
            if ($sourceValue === null) {
                continue;
            }

            $current = $state[$field];

            if ($current === null) {
                $fillFields[] = $field;

                continue;
            }

            if (! $this->valuesMatch($field, $current, $sourceValue)) {
                $conflictingFields[] = $field;
            }
        }

        if ($conflictingFields !== []) {
            $report['flagged_cases']++;
            $report['details']['flagged_for_manual_review'][] = [
                'patient_id' => (int) $patient->id,
                'case_id' => (int) $case->id,
                'conflicting_fields' => $conflictingFields,
                'reason' => 'Case already has different case-scoped values for these fields; they were kept.',
            ];
        }

        if ($fillFields === []) {
            $report['unchanged_cases']++;
            $report['details']['unchanged'][] = [
                'patient_id' => (int) $patient->id,
                'case_id' => (int) $case->id,
                'reason' => 'No blank case fields to fill from patient source data.',
            ];

            return;
        }

        if (! $dryRun) {
            $merged = $state;
            foreach ($fillFields as $field) {
                $merged[$field] = $source[$field];
            }

            $this->updateCaseReferralBackgroundAction->execute(
                $case,
                new UpdateCaseReferralBackgroundData(
                    referredByDr: $merged['referred_by_dr'],
                    dateOfReferral: $merged['date_of_referral'],
                    chiefComplaint: $merged['chief_complaint'],
                    pastMedicalHistory: $merged['past_medical_history'],
                    generalHealthStatus: $merged['general_health_status'],
                    activitiesPersonal: $merged['activities_personal'],
                    activitiesWork: $merged['activities_work'],
                    activitiesLeisure: $merged['activities_leisure'],
                    activitiesDevices: $merged['activities_devices'],
                    referralDiagnosis: $merged['referral_diagnosis'],
                    familyHistory: $merged['family_history'],
                    referralMedication: $merged['referral_medication'],
                ),
            );
        }

        $report['backfilled_cases']++;
        $report['details']['backfilled'][] = [
            'patient_id' => (int) $patient->id,
            'case_id' => (int) $case->id,
            'filled_fields' => $fillFields,
        ];
    }

    /**
     * @return array<string, ?string>|null
     */
    private function sourceData(Patient $patient): ?array
    {
        $source = [];

        foreach (self::FIELD_MAP as $caseField => $patientField) {
            $source[$caseField] = $patientField === 'referred_date'
                ? $patient->referred_date?->format('Y-m-d')
                : $this->normalizeOptionalString($patient->{$patientField});
        }

        foreach ($source as $value) {
            if ($value !== null) {
                return $source;
            }
        }

        return null;
    }

    /**
     * @return array<string, ?string>
     */
    private function targetState(Injury $case): array
    {
        $state = [];

        foreach (array_keys(self::FIELD_MAP) as $caseField) {
            $state[$caseField] = $caseField === 'date_of_referral'
                ? $case->date_of_referral?->format('Y-m-d')
                : $this->normalizeOptionalString($case->{$caseField});
        }

        return $state;
    }

    /**
     * The update action name-cases a changed referrer, so compare that field
     * case-insensitively to keep re-runs from flagging their own output.
     */
    private function valuesMatch(string $field, string $current, string $source): bool
    {
        if ($field === 'referred_by_dr') {
            return mb_strtolower($current) === mb_strtolower($source);
        }

        return $current === $source;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function writeReport(array $report, bool $dryRun): string
    {
        $dir = storage_path(self::REPORT_DIR);

        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $filename = sprintf(
            'case-referral-backfill-%s-%s.json',
            $dryRun ? 'dry-run' : 'apply',
            now()->format('Ymd-His'),
        );

        $path = $dir.'/'.$filename;

        file_put_contents(
            $path,
            json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        );

        return $path;
    }

    private function normalizeOptionalString(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
