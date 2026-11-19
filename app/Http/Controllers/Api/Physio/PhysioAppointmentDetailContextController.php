<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Http\Controllers\Api\Physio\Support\PhysioAppointmentDetailContext;
use App\Http\Controllers\Api\Physio\Support\PhysioAppointments;
use App\Http\Resources\Physio\Appointments\AppointmentDetailContextResource;
use Illuminate\Http\JsonResponse;

/**
 * Read-only extras of the appointment detail modal (last session, sessions of the day, whether the
 * day's fees are paid). Shared by the calendar and the patient appointments chain.
 */
final class PhysioAppointmentDetailContextController
{
    public function __construct(
        private readonly PhysioAppointments $appointments,
        private readonly PhysioAppointmentDetailContext $context,
    ) {}

    public function __invoke(string $appointment): JsonResponse
    {
        $row = $this->appointments->appointment($appointment, 'view');
        $context = $this->context->execute((int) auth()->id(), $row);
        $profile = auth()->user()?->therapistProfile;

        return (new AppointmentDetailContextResource(
            $context,
            (string) ($profile?->currency ?? 'USD'),
            (float) ($profile?->lbp_rate ?? 90000.0),
        ))->response();
    }
}
