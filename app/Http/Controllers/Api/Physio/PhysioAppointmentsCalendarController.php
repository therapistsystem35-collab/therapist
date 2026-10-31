<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Appointments\DTO\TherapistCalendarRangeQueryData;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentCalendarQueryService;
use App\Http\Requests\Api\PhysioAppointmentsCalendarRequest;
use App\Http\Resources\Api\Physio\PhysioCalendarEventResource;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/**
 * Thin React Batch E calendar feed: authorize → AppointmentCalendarQueryService.
 * Writes (book / drag / status) stay Filament until a later E sub-slice.
 */
final class PhysioAppointmentsCalendarController extends Controller
{
    public function __invoke(
        PhysioAppointmentsCalendarRequest $request,
        AppointmentCalendarQueryService $calendarQuery,
    ): JsonResponse {
        Gate::authorize('viewAny', AppointmentSchedule::class);

        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $start = $request->rangeStartDate();
        // FullCalendar range end is exclusive; match Filament getCalendarEvents.
        $endInclusive = Carbon::parse($request->input('end'))->subSecond()->format('Y-m-d');

        if (Carbon::parse($start)->gt(Carbon::parse($endInclusive))) {
            return response()->json(['data' => []]);
        }

        $events = $calendarQuery->forRange(new TherapistCalendarRangeQueryData(
            therapistId: $therapistId,
            start: $start,
            end: $endInclusive,
            status: $request->statusFilter(),
            patientId: $request->patientIdFilter(),
            locationType: $request->locationFilter(),
            guestName: $request->guestNameFilter(),
        ));

        return response()->json([
            'data' => PhysioCalendarEventResource::collection($events)->resolve(),
        ]);
    }
}
