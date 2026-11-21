<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Core\Export\ExportBinary;
use App\Core\Export\ExportLogoHelper;
use App\Core\Pdf\PdfRenderer;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Support\AppointmentsSchedulePrintProps;
use Carbon\Carbon;

final class ExportAppointmentsDayPdfAction
{
    public function __construct(
        private readonly AppointmentRepository $repository,
        private readonly AppointmentsSchedulePrintProps $props,
        private readonly PdfRenderer $pdfRenderer,
    ) {}

    public function execute(int $therapistId, string $therapistName, Carbon $date): ExportBinary
    {
        $date = $date->copy()->startOfDay();
        $appointments = $this->repository->getForDate(
            therapistId: $therapistId,
            date: $date->format('Y-m-d'),
        );
        $dayLabel = $date->format('l, F j, Y');
        $generatedAt = Carbon::now()->format('M d, Y \a\t g:i A');
        $rows = $this->props->rows($appointments);

        $contents = $this->pdfRenderer->render('appointments-schedule', [
            'logo' => ExportLogoHelper::logoDataUri(),
            'therapistName' => $therapistName,
            'title' => __('print.appointments_schedule.daily_title', [], 'en'),
            'period' => $dayLabel,
            'summary' => count($rows).' '.(count($rows) === 1 ? 'appointment' : 'appointments')
                .' · '.$this->props->hoursLabel($appointments),
            'days' => [[
                'label' => $dayLabel,
                'rows' => $rows,
            ]],
            'generatedAt' => $generatedAt,
            'footer' => __('print.appointments_schedule.footer', ['date' => $generatedAt], 'en'),
            'empty' => __('print.appointments_schedule.empty', [], 'en'),
        ], 'en');

        return new ExportBinary(
            contents: $contents,
            fileName: 'theralink-day-'.$date->format('Y-m-d').'.pdf',
            mimeType: 'application/pdf',
        );
    }
}
