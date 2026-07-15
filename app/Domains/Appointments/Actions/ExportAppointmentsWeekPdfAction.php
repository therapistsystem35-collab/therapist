<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Exports\DTO\GeneratedExportBinary;
use App\Domains\Exports\Support\ExportLogoHelper;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;

final class ExportAppointmentsWeekPdfAction
{
    public function __construct(
        private readonly IAppointmentRepository $repository,
    ) {}

    public function execute(int $therapistId, string $therapistName, Carbon $weekStart): GeneratedExportBinary
    {
        $weekStart = $weekStart->copy()->startOfWeek(Carbon::SUNDAY);
        $weekEnd = $weekStart->copy()->addDays(6);

        $appointments = $this->repository->getForRange(
            therapistId: $therapistId,
            start: $weekStart->format('Y-m-d'),
            end: $weekEnd->format('Y-m-d'),
        );

        $byDate = $appointments->groupBy(fn ($a) => $a->date->format('Y-m-d'));

        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $weekStart->copy()->addDays($i);
            $ds = $d->format('Y-m-d');

            $days[] = [
                'label' => $d->format('l, M d Y'),
                'date' => $ds,
                'appointments' => $byDate->get($ds, collect())
                    ->sortBy('time')
                    ->values()
                    ->all(),
            ];
        }

        $weekLabel = $weekStart->format('M d').' – '.$weekEnd->format('M d, Y');
        $header = ExportLogoHelper::pdfHeader($therapistName, $weekLabel);

        $pdf = Pdf::loadView(
            'filament.physio.appointments.week-print',
            [
                'days' => $days,
                'therapistName' => $header['therapistName'],
                'weekLabel' => $weekLabel,
                'header' => $header,
            ],
        )->setPaper('A4', 'portrait');

        return new GeneratedExportBinary(
            contents: $pdf->output(),
            fileName: 'schedule-'.$weekStart->format('Y-m-d').'.pdf',
            mimeType: 'application/pdf',
        );
    }
}
