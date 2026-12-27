<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\Actions\CreateBlockAndRejectRequestsAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\CreateBookingBlockData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Presentation\AppointmentCalendarFeed;
use App\Domains\Booking\Services\BookingRequestSheetService;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

// ─── Gating ────────────────────────────────────────────────────────────────

// ─── Rows ──────────────────────────────────────────────────────────────────

// ─── Conflicts (edges 3, 8, 9) ─────────────────────────────────────────────

it('does not call a request a conflict just because the notice window passed', function (): void {
    [$therapist, [$location]] = acceptSetUp(['response_window_hours' => 72]);
    $request = acceptPending($therapist, $location);
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 4)->setTime(9, 0));

    expect(app(BookingRequestSheetService::class)->conflictFor($request))->toBeNull();
});

// ─── Actions ───────────────────────────────────────────────────────────────

// ─── Calendar: placeholders and the Online booked badge ────────────────────

function pageEvents(string $from = '2026-11-01T00:00:00', string $to = '2026-11-08T00:00:00'): array
{
    return app(AppointmentCalendarFeed::class)->events((int) auth()->id(), $from, $to);
}

it('shows pending requests as faded, non draggable placeholders that are not appointments', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    acceptPending($therapist, $location, '71 123 456', 'Rami Khoury');

    $events = pageEvents();

    expect($events)->toHaveCount(1)
        ->and($events[0]['title'])->toBe('Request · Rami Khoury')
        ->and($events[0]['className'])->toContain('appt-fc-event--pending')
        ->and($events[0]['editable'])->toBeFalse()
        ->and($events[0]['startEditable'])->toBeFalse()
        ->and($events[0]['durationEditable'])->toBeFalse()
        ->and($events[0]['start'])->toBe('2026-11-04T10:00:00')
        ->and($events[0]['end'])->toBe('2026-11-04T11:00:00')
        ->and($events[0]['extendedProps'])->not->toHaveKey('appointment_id')
        ->and($events[0]['extendedProps'])->not->toHaveKey('detail')
        ->and($events[0]['extendedProps']['pending_request'])->toBeTrue()
        ->and(AppointmentSchedule::query()->count())->toBe(0);
});

it('gives the calendar entry the key of its own card', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    acceptPending($therapist, $location, '71 123 456', 'Rami Khoury');

    $row = app(BookingRequestSheetService::class)->rows((int) $therapist->id)[0];

    expect($row['key'])->toBeString()->not->toBeEmpty()
        ->and(pageEvents()[0]['extendedProps']['request_key'])->toBe($row['key']);
});

it('drops the placeholder once the request is accepted and shows a normal appointment with the badge flag (edge 41)', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id));

    $events = pageEvents();

    expect($events)->toHaveCount(1)
        ->and($events[0]['className'])->not->toContain('appt-fc-event--pending')
        ->and($events[0]['className'])->toContain('appt-fc-event--online')
        ->and($events[0]['extendedProps']['online_booked'])->toBeTrue()
        ->and($events[0]['extendedProps']['detail']['isOnlineBooked'])->toBeTrue()
        ->and($events[0]['extendedProps'])->toHaveKey('appointment_id')
        ->and($events[0]['title'])->toBe('Rami Khoury');
});

it('marks a directly confirmed appointment online booked and a manual one not', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');
    createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'bookingCode' => bookingCodeFor($patient), 'fullName' => null]);
    availabilityAppointment($therapist, $location, '2026-11-05', '14:00');

    $events = collect(pageEvents())->keyBy(fn ($e) => $e['start']);

    expect($events['2026-11-04T10:00:00']['className'])->toContain('appt-fc-event--online')
        ->and($events['2026-11-05T14:00:00']['className'])->not->toContain('appt-fc-event--online')
        ->and($events['2026-11-05T14:00:00']['extendedProps']['online_booked'])->toBeFalse()
        ->and($events['2026-11-05T14:00:00']['extendedProps']['detail']['isOnlineBooked'])->toBeFalse();
});

// ─── Block with waiting requests: reject all (spec 5.4.2) ──────────────────

it('takes the therapist lock before it reads the waiting requests for "Reject all"', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    acceptPending($therapist, $location, '71 100 001');
    $order = [];

    DB::listen(function ($query) use (&$order): void {
        if (str_contains($query->sql, 'pg_advisory_xact_lock')) {
            $order[] = 'lock';
        } elseif (str_contains($query->sql, 'from "booking_requests"') && str_contains($query->sql, '"status" = ?')) {
            $order[] = 'requests';
        }
    });

    app(CreateBlockAndRejectRequestsAction::class)->execute(new CreateBookingBlockData(
        kind: 'full_day', startDate: '2026-11-04', endDate: '2026-11-04', startTime: null, endTime: null, locationId: null, label: null,
    ));

    expect($order[0] ?? null)->toBe('lock')->and($order)->toContain('requests');
});
