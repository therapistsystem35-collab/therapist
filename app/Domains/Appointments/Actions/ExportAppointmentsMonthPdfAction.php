<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Core\Export\ExportBinary;
use App\Core\Export\ExportLogoHelper;
use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;

final class ExportAppointmentsMonthPdfAction
{
    public function __construct(
        private readonly IAppointmentRepository $repository,
    ) {}

    public function execute(int $therapistId, string $therapistName, Carbon $monthAnchor): ExportBinary
    {
        $monthStart = $monthAnchor->copy()->startOfMonth();
        $monthEnd = $monthAnchor->copy()->endOfMonth();
        $daysInMonth = (int) $monthStart->daysInMonth;

        $appointments = $this->repository->getForRange(
            therapistId: $therapistId,
            start: $monthStart->format('Y-m-d'),
            end: $monthEnd->format('Y-m-d'),
        );

        $byDate = $appointments->groupBy(fn ($a) => $a->date->format('Y-m-d'));

        $days = [];
        for ($i = 0; $i < $daysInMonth; $i++) {
            $d = $monthStart->copy()->addDays($i);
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

        $monthLabel = $monthStart->format('F Y');
        $header = ExportLogoHelper::pdfHeader($therapistName, $monthLabel);

        $pdf = Pdf::loadView(
            'filament.physio.appointments.month-print',
            [
                'days' => $days,
                'therapistName' => $header['therapistName'],
                'monthLabel' => $monthLabel,
                'header' => $header,
            ],
        )->setPaper('A4', 'portrait');

        return new ExportBinary(
            contents: $pdf->output(),
            fileName: 'schedule-'.$monthStart->format('Y-m').'.pdf',
            mimeType: 'application/pdf',
        );
    }
}
