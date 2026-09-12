<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Core\Logging\LogRedactor;
use App\Domains\Patients\Actions\ExportMonthlyNeglectedCasesReportAction;
use App\Domains\Patients\DTO\Patient\MonthlyNeglectedCasesReportResultData;
use App\Domains\Patients\Interface\Repositories\IMonthlyNeglectedCasesReportDeliveryRepository;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Interface\Services\IMonthlyNeglectedCasesMailer;
use App\Domains\Patients\Interface\Services\IMonthlyNeglectedCasesReportService;
use App\Domains\Subscriptions\Interface\Services\IFeatureAccessService;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

final class MonthlyNeglectedCasesReportService implements IMonthlyNeglectedCasesReportService
{
    public function __construct(
        private readonly IPatientRepository $patientRepository,
        private readonly IMonthlyNeglectedCasesReportDeliveryRepository $deliveryRepository,
        private readonly ExportMonthlyNeglectedCasesReportAction $exportAction,
        private readonly IMonthlyNeglectedCasesMailer $mailer,
        private readonly IAuditLogService $auditLogService,
        private readonly IFeatureAccessService $featureAccessService,
    ) {}

    public function send(CarbonImmutable $reportMonth): MonthlyNeglectedCasesReportResultData
    {
        $month = $reportMonth->startOfMonth();
        $counts = [
            'sent' => 0,
            'without_cases' => 0,
            'without_email' => 0,
            'duplicates' => 0,
            'failed' => 0,
        ];

        TherapistProfile::query()
            ->whereHas('user', static fn ($query) => $query
                ->where('is_active', true)
                ->whereNull('blocked_at'))
            ->with('user')
            ->chunkById(100, function (Collection $profiles) use ($month, &$counts): void {
                foreach ($profiles as $profile) {
                    $user = $profile->user;

                    if (! $user instanceof User) {
                        continue;
                    }

                    if (! $this->featureAccessService->hasAutomation((int) $user->id)) {
                        continue;
                    }

                    if (TherapistSubscriptionGuard::isLockedOut($user)) {
                        continue;
                    }

                    $this->processTherapist($profile, $user, $month, $counts);
                }
            });

        return new MonthlyNeglectedCasesReportResultData(
            sent: $counts['sent'],
            withoutCases: $counts['without_cases'],
            withoutEmail: $counts['without_email'],
            duplicates: $counts['duplicates'],
            failed: $counts['failed'],
        );
    }

    /** @param array<string, int> $counts */
    private function processTherapist(
        TherapistProfile $profile,
        User $user,
        CarbonImmutable $month,
        array &$counts,
    ): void {
        $deliveryId = null;

        try {
            $rows = $this->patientRepository->findAllPendingFollowUpsForTherapist((int) $user->id);

            if ($rows->isEmpty()) {
                $counts['without_cases']++;

                return;
            }

            if (trim((string) $user->email) === '') {
                $counts['without_email']++;
                Log::warning('monthly_neglected_cases_report.missing_email', [
                    'therapist_profile_id' => (int) $profile->id,
                    'therapist_user_id' => (int) $user->id,
                    'report_month' => $month->toDateString(),
                ]);

                return;
            }

            $deliveryId = $this->deliveryRepository->claim((int) $user->id, $month);

            if ($deliveryId === null) {
                $counts['duplicates']++;

                return;
            }

            $report = $this->exportAction->execute($rows, $month);
            $this->mailer->send($user, $month, $rows->count(), $report);

            if (! $this->deliveryRepository->markSent($deliveryId)) {
                throw new RuntimeException('Monthly neglected cases report delivery could not be marked sent.');
            }

            $counts['sent']++;
            $this->auditSuccessfulDelivery($user, $month, $rows->count());
        } catch (Throwable $failure) {
            $counts['failed']++;

            if ($deliveryId !== null) {
                try {
                    $this->deliveryRepository->markFailed($deliveryId, $failure::class);
                } catch (Throwable $stateFailure) {
                    Log::error('monthly_neglected_cases_report.state_update_failed', [
                        'therapist_user_id' => (int) $user->id,
                        'report_month' => $month->toDateString(),
                        'exception_type' => $stateFailure::class,
                    ]);
                }
            }

            Log::error('monthly_neglected_cases_report.delivery_failed', [
                'therapist_profile_id' => (int) $profile->id,
                'therapist_user_id' => (int) $user->id,
                'report_month' => $month->toDateString(),
                'exception_type' => $failure::class,
                'message' => LogRedactor::maskSensitiveSubstrings($failure->getMessage()),
            ]);
        }
    }

    private function auditSuccessfulDelivery(User $user, CarbonImmutable $month, int $rowCount): void
    {
        try {
            $this->auditLogService->log(
                'patient.monthly_neglected_cases_report_sent',
                $user,
                null,
                [],
                [
                    'report_month' => $month->toDateString(),
                    'row_count' => $rowCount,
                    'format' => 'xlsx',
                    'channel' => 'email',
                ],
            );
        } catch (Throwable $failure) {
            Log::error('monthly_neglected_cases_report.audit_failed', [
                'therapist_user_id' => (int) $user->id,
                'report_month' => $month->toDateString(),
                'exception_type' => $failure::class,
            ]);
        }
    }
}
