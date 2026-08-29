<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Services;

use App\Domains\Injuries\Actions\UpdateCaseReferralBackgroundAction;
use App\Domains\Injuries\DTO\UpdateCaseReferralBackgroundData;
use App\Domains\Injuries\Interface\Services\ICaseReferralBackfillService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;

final class CaseReferralBackfillService implements ICaseReferralBackfillService
{
    private const REPORT_DIR = 'app/reports/case-referral-backfill';

    public function __construct(
        private readonly UpdateCaseReferralBackgroundAction $updateCaseReferralBackgroundAction,
    ) {}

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

                    if ($cases->count() > 1) {
                        foreach ($cases->slice(1) as $case) {
                            $report['flagged_cases']++;
                            $report['details']['flagged_for_manual_review'][] = [
                                'patient_id' => (int) $patient->id,
                                'case_id' => (int) $case->id,
                                'reason' => 'Patient has multiple cases; only newest case is eligible for automatic backfill.',
                            ];
                        }
                    }

                    /** @var Injury $targetCase */
                    $targetCase = $cases->first();

                    $state = $this->targetState($targetCase);

                    if ($this->caseHasConflictingExistingValues($state, $source)) {
                        $report['flagged_cases']++;
                        $report['details']['flagged_for_manual_review'][] = [
                            'patient_id' => (int) $patient->id,
                            'case_id' => (int) $targetCase->id,
                            'reason' => 'Target case already has case-scoped referral/background data.',
                        ];

                        continue;
                    }

                    if ($this->targetAlreadyMatchesSource($state, $source)) {
                        $report['unchanged_cases']++;
                        $report['details']['unchanged'][] = [
                            'patient_id' => (int) $patient->id,
                            'case_id' => (int) $targetCase->id,
                            'reason' => 'Target case already matches patient source data.',
                        ];

                        continue;
                    }

                    if (! $dryRun) {
                        $this->updateCaseReferralBackgroundAction->execute(
                            $targetCase,
                            new UpdateCaseReferralBackgroundData(
                                referredByDr: $source['referred_by_dr'],
                                dateOfReferral: $source['date_of_referral'],
                                chiefComplaint: $source['chief_complaint'],
                                pastMedicalHistory: $source['past_medical_history'],
                                generalHealthStatus: $source['general_health_status'],
                                activitiesPersonal: $source['activities_personal'],
                                activitiesWork: $source['activities_work'],
                                activitiesLeisure: $source['activities_leisure'],
                                activitiesDevices: $source['activities_devices'],
                            ),
                        );
                    }

                    $report['backfilled_cases']++;
                    $report['details']['backfilled'][] = [
                        'patient_id' => (int) $patient->id,
                        'case_id' => (int) $targetCase->id,
                        'mode' => $cases->count() === 1 ? 'single_case' : 'multi_case_latest_only',
                    ];
                }
            });

        $report['report_path'] = $this->writeReport($report, $dryRun);

        return $report;
    }

    /**
     * @return array<string, ?string>|null
     */
    private function sourceData(Patient $patient): ?array
    {
        $source = [
            'referred_by_dr' => $this->normalizeOptionalString($patient->reffered_by),
            'date_of_referral' => $patient->referred_date?->format('Y-m-d'),
            'chief_complaint' => $this->normalizeOptionalString($patient->note),
            'past_medical_history' => $this->normalizeOptionalString($patient->pmh),
            'general_health_status' => $this->normalizeOptionalString($patient->general_health_status),
            'activities_personal' => $this->normalizeOptionalString($patient->activities_personal),
            'activities_work' => $this->normalizeOptionalString($patient->activities_work),
            'activities_leisure' => $this->normalizeOptionalString($patient->activities_leisure),
            'activities_devices' => $this->normalizeOptionalString($patient->activities_devices),
        ];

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
        return [
            'referred_by_dr' => $this->normalizeOptionalString($case->referred_by_dr),
            'date_of_referral' => $case->date_of_referral?->format('Y-m-d'),
            'chief_complaint' => $this->normalizeOptionalString($case->chief_complaint),
            'past_medical_history' => $this->normalizeOptionalString($case->past_medical_history),
            'general_health_status' => $this->normalizeOptionalString($case->general_health_status),
            'activities_personal' => $this->normalizeOptionalString($case->activities_personal),
            'activities_work' => $this->normalizeOptionalString($case->activities_work),
            'activities_leisure' => $this->normalizeOptionalString($case->activities_leisure),
            'activities_devices' => $this->normalizeOptionalString($case->activities_devices),
        ];
    }

    /**
     * @param  array<string, ?string>  $target
     * @param  array<string, ?string>  $source
     */
    private function targetAlreadyMatchesSource(array $target, array $source): bool
    {
        return $target === $source;
    }

    /**
     * @param  array<string, ?string>  $target
     * @param  array<string, ?string>  $source
     */
    private function caseHasConflictingExistingValues(array $target, array $source): bool
    {
        foreach ($target as $field => $currentValue) {
            if ($currentValue === null) {
                continue;
            }

            if ($currentValue !== ($source[$field] ?? null)) {
                return true;
            }
        }

        return false;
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
