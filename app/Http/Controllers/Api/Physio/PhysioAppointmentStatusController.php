<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Appointments\Actions\GetTherapistAppointmentStatsAction;
use App\Domains\Appointments\Exceptions\InvalidStatusTransitionException;
use App\Domains\Appointments\Requests\PhysioAppointmentRules;
use App\Domains\Appointments\Services\AppointmentService;
use App\Http\Controllers\Api\Physio\Support\PhysioAppointments;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Status buttons on the appointment detail modal. AppointmentService owns which moves are legal,
 * so a move it refuses comes back as a 422 on `status`.
 */
final class PhysioAppointmentStatusController
{
    public function __construct(
        private readonly PhysioAppointments $appointments,
        private readonly AppointmentService $service,
    ) {}

    public function __invoke(Request $request, string $appointment): JsonResponse
    {
        $therapistId = (int) auth()->id();
        $row = $this->appointments->appointment($appointment, 'update');

        $validated = $request->validate(PhysioAppointmentRules::status());
        $id = (int) $row->id;

        try {
            match ($validated['status']) {
                'completed' => $this->service->complete($id, $therapistId),
                'missed' => $this->service->markNoShow($id, $therapistId),
                'cancelled' => $this->service->cancel($id, $therapistId),
                default => $this->service->revertToScheduled($id, $therapistId),
            };
        } catch (InvalidStatusTransitionException $exception) {
            throw ValidationException::withMessages(['status' => $exception->getMessage()]);
        }

        GetTherapistAppointmentStatsAction::forgetCache($therapistId);

        return MutationResultResource::of(['saved' => true]);
    }
}
