<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Patients\Interface\Repositories\IMonthlyNeglectedCasesReportDeliveryRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class MonthlyNeglectedCasesReportDeliveryRepository implements IMonthlyNeglectedCasesReportDeliveryRepository
{
    private const string TABLE = 'monthly_neglected_cases_report_deliveries';

    public function claim(int $therapistUserId, CarbonImmutable $reportMonth): ?int
    {
        return DB::transaction(function () use ($therapistUserId, $reportMonth): ?int {
            $month = $reportMonth->startOfMonth()->toDateString();
            $now = now();

            $inserted = DB::table(self::TABLE)->insertOrIgnore([
                'therapist_user_id' => $therapistUserId,
                'report_month' => $month,
                'status' => 'processing',
                'started_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($inserted === 0) {
                $reclaimed = DB::table(self::TABLE)
                    ->where('therapist_user_id', $therapistUserId)
                    ->where('report_month', $month)
                    ->where('status', 'failed')
                    ->update([
                        'status' => 'processing',
                        'started_at' => $now,
                        'sent_at' => null,
                        'failed_at' => null,
                        'failure_type' => null,
                        'updated_at' => $now,
                    ]);

                if ($reclaimed !== 1) {
                    return null;
                }
            }

            $id = DB::table(self::TABLE)
                ->where('therapist_user_id', $therapistUserId)
                ->where('report_month', $month)
                ->value('id');

            return $id !== null ? (int) $id : null;
        });
    }

    public function markSent(int $deliveryId): bool
    {
        return DB::table(self::TABLE)
            ->where('id', $deliveryId)
            ->where('status', 'processing')
            ->update([
                'status' => 'sent',
                'sent_at' => now(),
                'failed_at' => null,
                'failure_type' => null,
                'updated_at' => now(),
            ]) === 1;
    }

    public function markFailed(int $deliveryId, string $failureType): void
    {
        DB::table(self::TABLE)
            ->where('id', $deliveryId)
            ->where('status', 'processing')
            ->update([
                'status' => 'failed',
                'failed_at' => now(),
                'failure_type' => mb_substr($failureType, 0, 255),
                'updated_at' => now(),
            ]);
    }
}
