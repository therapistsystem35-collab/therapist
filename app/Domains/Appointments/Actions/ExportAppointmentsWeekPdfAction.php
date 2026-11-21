<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Core\Export\ExportBinary;
use App\Core\Export\ExportLogoHelper;
use App\Core\Pdf\PdfRenderer;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Support\AppointmentsSchedulePrintProps;
use Carbon\Carbon;

final class ExportAppointmentsWeekPdfAction
{
    public function __construct(
        private readonly AppointmentRepository $repository,
        private readonly AppointmentsSchedulePrintProps $props,
        private readonly PdfRenderer $pdfRenderer,
    ) {}

    public function execute(int $therapistId, string $therapistName, Carbon $weekStart): ExportBinary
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
            $dayAppointments = $byDate->get($ds, collect());
            $days[] = [
                'label' => $d->format('l, M d Y'),
                'rows' => $this->props->rows($dayAppointments),
            ];
        }

        $weekLabel = $weekStart->format('M d').' – '.$weekEnd->format('M d, Y');
        $generatedAt = Carbon::now()->format('M d, Y \a\t g:i A');

        $contents = $this->pdfRenderer->render('appointments-schedule', [
            'logo' => ExportLogoHelper::logoDataUri(),
            'therapistName' => $therapistName,
            'title' => __('print.appointments_schedule.weekly_title', [], 'en'),
            'period' => $weekLabel,
            'summary' => null,
            'days' => $days,
            'generatedAt' => $generatedAt,
            'footer' => __('print.appointments_schedule.footer', ['date' => $generatedAt], 'en'),
            'empty' => __('print.appointments_schedule.empty', [], 'en'),
        ], 'en');

        return new ExportBinary(
            contents: $contents,
            fileName: 'schedule-'.$weekStart->format('Y-m-d').'.pdf',
            mimeType: 'application/pdf',
        );
    }
}
