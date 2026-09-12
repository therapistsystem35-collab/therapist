<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Core\Export\ExportBinary;
use App\Domains\Patients\Interface\Services\IMonthlyNeglectedCasesMailer;
use App\Domains\Patients\Mail\MonthlyNeglectedCasesReportMail;
use App\Domains\Users\Models\User;
use App\Domains\Users\Presenters\UserNamePresenter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

final class LaravelMonthlyNeglectedCasesMailer implements IMonthlyNeglectedCasesMailer
{
    public function send(User $therapist, CarbonImmutable $reportMonth, int $caseCount, ExportBinary $report): void
    {
        $therapistName = UserNamePresenter::format($therapist);

        Mail::to((string) $therapist->email, $therapistName)
            ->send(new MonthlyNeglectedCasesReportMail(
                therapistName: $therapistName,
                reportMonth: $reportMonth,
                caseCount: $caseCount,
                report: $report,
            ));
    }
}
