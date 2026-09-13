<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Core\Export\ExportBinary;
use App\Domains\Patients\Mail\MonthlyNeglectedCasesReportMail;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

final class LaravelMonthlyNeglectedCasesMailer
{
    public function send(User $therapist, CarbonImmutable $reportMonth, int $caseCount, ExportBinary $report): void
    {
        $therapistName = $therapist?->fullName() ?? '';

        Mail::to((string) $therapist->email, $therapistName)
            ->send(new MonthlyNeglectedCasesReportMail(
                therapistName: $therapistName,
                reportMonth: $reportMonth,
                caseCount: $caseCount,
                report: $report,
            ));
    }
}
