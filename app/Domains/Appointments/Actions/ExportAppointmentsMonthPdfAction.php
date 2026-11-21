<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Core\Export\ExportBinary;
use App\Core\Export\ExportLogoHelper;
use App\Core\Pdf\PdfRenderer;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Support\AppointmentsSchedulePrintProps;
use Carbon\Carbon;

final class ExportAppointmentsMonthPdfAction
{
    public function __construct(
        private readonly AppointmentRepository $repository,
        private readonly AppointmentsSchedulePrintProps $props,
        private readonly PdfRenderer $pdfRenderer,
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
            $dayAppointments = $byDate->get($ds, collect());
            // Skip empty days in the month PDF to keep the file short.
            if ($dayAppointments->isEmpty()) {
                continue;
            }
            $days[] = [
                'label' => $d->format('l, M d Y'),
                'rows' => $this->props->rows($dayAppointments),
            ];
        }

        $monthLabel = $monthStart->format('F Y');
        $generatedAt = Carbon::now()->format('M d, Y \a\t g:i A');

        $contents = $this->pdfRenderer->render('appointments-schedule', [
            'logo' => ExportLogoHelper::logoDataUri(),
            'therapistName' => $therapistName,
            'title' => __('print.appointments_schedule.monthly_title', [], 'en'),
            'period' => $monthLabel,
            'summary' => null,
            'days' => $days,
            'generatedAt' => $generatedAt,
            'footer' => __('print.appointments_schedule.footer', ['date' => $generatedAt], 'en'),
            'empty' => __('print.appointments_schedule.empty', [], 'en'),
        ], 'en');

        return new ExportBinary(
            contents: $contents,
            fileName: 'schedule-'.$monthStart->format('Y-m').'.pdf',
            mimeType: 'application/pdf',
        );
    }
}
