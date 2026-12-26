<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Logging\LogRedactor;
use App\Domains\Patients\Actions\ExportMonthlyNeglectedCasesReportAction;
use App\Domains\Patients\DTO\Patient\MonthlyNeglectedCasesReportResultData;
use App\Domains\Patients\Jobs\SendMonthlyNeglectedCasesReportJob;
use App\Domains\Patients\Repositories\MonthlyNeglectedCasesReportDeliveryRepository;
use App\Domains\Patients\Repositories\PatientCaseMetricsRepository;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

final class MonthlyNeglectedCasesReportService
{
    public function __construct(
        private readonly PatientCaseMetricsRepository $patientRepository,
        private readonly MonthlyNeglectedCasesReportDeliveryRepository $deliveryRepository,
        private readonly ExportMonthlyNeglectedCasesReportAction $exportAction,
        private readonly LaravelMonthlyNeglectedCasesMailer $mailer,
        private readonly AuditLogService $auditLogService,
        private readonly FeatureAccessService $featureAccessService,
    ) {}

    /**
     * Command path: enqueue one job per eligible therapist. Excel + SMTP run on the worker.
     */
    public function send(CarbonImmutable $reportMonth): MonthlyNeglectedCasesReportResultData
    {
        $month = $reportMonth->startOfMonth();
        $dispatched = 0;

        TherapistProfile::query()
            ->whereHas('user', static fn ($query) => $query
                ->where('is_active', true)
                ->whereNull('blocked_at'))
            ->with('user')
            ->chunkById(100, function (Collection $profiles) use ($month, &$dispatched): void {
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

                    SendMonthlyNeglectedCasesReportJob::dispatch(
                        (int) $user->id,
                        $month->toDateString(),
                    );
                    $dispatched++;
                }
            });

        return new MonthlyNeglectedCasesReportResultData(dispatched: $dispatched);
    }

    /**
     * Worker path: build the workbook and send mail for one therapist.
     */
    public function deliverForTherapist(int $therapistUserId, CarbonImmutable $reportMonth): void
    {
        $month = $reportMonth->startOfMonth();
        $user = User::query()->find($therapistUserId);

        if (! $user instanceof User || ! $user->is_active || $user->blocked_at !== null) {
            return;
        }

        if (! $this->featureAccessService->hasAutomation($therapistUserId)) {
            return;
        }

        if (TherapistSubscriptionGuard::isLockedOut($user)) {
            return;
        }

        $profile = TherapistProfile::query()->where('user_id', $therapistUserId)->first();

        if ($profile === null) {
            return;
        }

        $this->processTherapist($profile, $user, $month);
    }

    private function processTherapist(
        TherapistProfile $profile,
        User $user,
        CarbonImmutable $month,
    ): void {
        $deliveryId = null;

        try {
            $rows = $this->patientRepository->findAllPendingFollowUpsForTherapist((int) $user->id);

            if ($rows->isEmpty()) {
                return;
            }

            if (trim((string) $user->email) === '') {
                Log::warning('monthly_neglected_cases_report.missing_email', [
                    'therapist_profile_id' => (int) $profile->id,
                    'therapist_user_id' => (int) $user->id,
                    'report_month' => $month->toDateString(),
                ]);

                return;
            }

            $deliveryId = $this->deliveryRepository->claim((int) $user->id, $month);

            if ($deliveryId === null) {
                return;
            }

            $report = $this->exportAction->execute($rows, $month);
            $this->mailer->send($user, $month, $rows->count(), $report);

            if (! $this->deliveryRepository->markSent($deliveryId)) {
                throw new RuntimeException('Monthly neglected cases report delivery could not be marked sent.');
            }

            $this->auditSuccessfulDelivery($user, $month, $rows->count());
        } catch (Throwable $failure) {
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
                AuditAction::PatientMonthlyNeglectedCasesReportSent,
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
