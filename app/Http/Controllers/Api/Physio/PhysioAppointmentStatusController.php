<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Actions\GetTherapistAppointmentStatsAction;
use App\Domains\Appointments\Exceptions\InvalidStatusTransitionException;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Services\AppointmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Status buttons on the appointment detail modal. AppointmentService owns which moves are legal,
 * so a move it refuses comes back as a 422 on `status`.
 */
final class PhysioAppointmentStatusController
{
    public function __construct(
        private readonly AppointmentRepository $appointments,
        private readonly AppointmentService $service,
    ) {}

    public function __invoke(Request $request, string $appointment): JsonResponse
    {
        $therapistId = (int) auth()->id();
        $row = $this->appointments->findForTherapist(EncryptedId::decode($appointment), $therapistId);
        abort_if($row === null, 404);
        Gate::authorize('update', $row);

        $validated = $request->validate(['status' => ['required', 'in:scheduled,completed,missed,cancelled']]);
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

        return response()->json(['saved' => true]);
    }
}
