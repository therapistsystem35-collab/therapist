<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Exports\DTO\GeneratedExportBinary;
use App\Domains\Exports\Support\ExportLogoHelper;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;

final class ExportAppointmentsDayPdfAction
{
    public function __construct(
        private readonly IAppointmentRepository $repository,
    ) {}

    public function execute(int $therapistId, string $therapistName, Carbon $date): GeneratedExportBinary
    {
        $date = $date->copy()->startOfDay();

        $appointments = $this->repository
            ->getForDate(
                therapistId: $therapistId,
                date: $date->format('Y-m-d'),
            )
            ->loadMissing('patient.user:id,first_name,last_name,phone')
            ->sortBy('time')
            ->values();

        $totalMinutes = (int) $appointments
            ->reject(fn ($a): bool => $a->status === AppointmentStatus::Cancelled)
            ->sum(fn ($a): int => (int) $a->duration);

        $hours = intdiv($totalMinutes, 60);
        $minutes = $totalMinutes % 60;
        $hoursLabel = match (true) {
            $totalMinutes === 0 => '0m booked',
            $hours === 0 => "{$minutes}m booked",
            $minutes === 0 => "{$hours}h booked",
            default => "{$hours}h {$minutes}m booked",
        };

        $dayLabel = $date->format('l, F j, Y');
        $header = ExportLogoHelper::pdfHeader($therapistName, $dayLabel);

        $pdf = Pdf::loadView(
            'filament.physio.appointments.day-print',
            [
                'appointments' => $appointments,
                'dayLabel' => $dayLabel,
                'apptCount' => $appointments->count(),
                'hoursLabel' => $hoursLabel,
                'therapistName' => $header['therapistName'],
                'header' => $header,
            ],
        )->setPaper('A4', 'portrait');

        return new GeneratedExportBinary(
            contents: $pdf->output(),
            fileName: 'theralink-day-'.$date->format('Y-m-d').'.pdf',
            mimeType: 'application/pdf',
        );
    }
}
