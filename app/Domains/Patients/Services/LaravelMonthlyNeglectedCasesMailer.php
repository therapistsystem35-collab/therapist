<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Core\Export\ExportBinary;
use App\Domains\Patients\Interface\Services\IMonthlyNeglectedCasesMailer;
use App\Domains\Patients\Mail\MonthlyNeglectedCasesReportMail;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

final class LaravelMonthlyNeglectedCasesMailer implements IMonthlyNeglectedCasesMailer
{
    public function send(User $therapist, CarbonImmutable $reportMonth, int $caseCount, ExportBinary $report): void
    {
        Mail::to((string) $therapist->email, $therapist->fullName())
            ->send(new MonthlyNeglectedCasesReportMail(
                therapistName: $therapist->fullName(),
                reportMonth: $reportMonth,
                caseCount: $caseCount,
                report: $report,
            ));
    }
}
