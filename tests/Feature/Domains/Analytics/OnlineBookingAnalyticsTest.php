<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\Repositories\OnlineBookingAnalyticsRepository;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

it('matches fixed online appointment totals and patient types against SQL for the selected period', function (): void {
    $therapist = User::factory()->therapist()->create();
    App\Domains\Therapists\Models\TherapistProfile::factory()->physicalTherapist()->for($therapist)->create(['timezone' => 'Asia/Beirut']);
    $location = TherapistLocation::factory()->forTherapistUser((int) $therapist->id)->create();

    $anotherTherapist = User::factory()->therapist()->create();
    App\Domains\Therapists\Models\TherapistProfile::factory()->physicalTherapist()->for($anotherTherapist)->create(['timezone' => 'Asia/Beirut']);
    $anotherLocation = TherapistLocation::factory()->forTherapistUser((int) $anotherTherapist->id)->create();

    $makeAppointment = static function (User $owner, TherapistLocation $place, string $date, string $type, string $appointmentStatus = 'scheduled', string $source = 'online_booking', string $requestStatus = 'accepted'): AppointmentSchedule {
        $appointment = AppointmentSchedule::factory()->create([
            'therapist_id' => $owner->id, 'therapist_location_id' => $place->id, 'date' => $date,
            'status' => $appointmentStatus, 'source' => $source,
        ]);
        BookingRequest::factory()->create([
            'therapist_id' => $owner->id, 'therapist_location_id' => $place->id, 'patient_type' => $type,
            'status' => $requestStatus, 'appointment_schedule_id' => $appointment->id, 'date' => $date,
        ]);

        return $appointment;
    };

    $makeAppointment($therapist, $location, '2026-03-02', 'new');
    $makeAppointment($therapist, $location, '2026-03-12', 'returning', 'completed');
    $makeAppointment($therapist, $location, '2026-03-22', 'new', 'missed');
    $makeAppointment($therapist, $location, '2026-03-25', 'returning', 'cancelled');
    $makeAppointment($therapist, $location, '2026-03-28', 'new', 'scheduled', 'online_booking', 'pending');
    $makeAppointment($therapist, $location, '2026-02-28', 'new');
    $makeAppointment($therapist, $location, '2026-04-01', 'returning');
    $makeAppointment($therapist, $location, '2026-03-16', 'returning', 'scheduled', 'manual');
    $makeAppointment($anotherTherapist, $anotherLocation, '2026-03-16', 'returning');

    $from = Carbon::parse('2026-03-01', 'Asia/Beirut');
    $to = Carbon::parse('2026-03-31', 'Asia/Beirut');
    $actual = app(OnlineBookingAnalyticsRepository::class)->summarize((int) $therapist->id, $from, $to);
    $sqlCounts = DB::table('appointment_schedules as appointments')
        ->join('booking_requests as requests', 'requests.appointment_schedule_id', '=', 'appointments.id')
        ->where('appointments.therapist_id', $therapist->id)->where('requests.status', 'accepted')
        ->where('appointments.source', 'online_booking')->whereBetween('appointments.date', ['2026-03-01', '2026-03-31'])
        ->where('appointments.status', '!=', 'cancelled')
        ->selectRaw('COUNT(DISTINCT appointments.id) AS total')
        ->selectRaw("COUNT(DISTINCT CASE WHEN requests.patient_type = 'new' THEN appointments.id END) AS new_patients")
        ->selectRaw("COUNT(DISTINCT CASE WHEN requests.patient_type = 'returning' THEN appointments.id END) AS returning_patients")
        ->first();
    $expected = ['total' => (int) $sqlCounts->total, 'new_patients' => (int) $sqlCounts->new_patients, 'returning_patients' => (int) $sqlCounts->returning_patients];

    expect($actual)->toBe($expected)->and($actual['new_patients'] + $actual['returning_patients'])->toBe($actual['total']);
    $this->actingAs($therapist)->getJson('/api/physio/analysis?period=monthly&dateFrom=2026-03-01&dateTo=2026-03-31')
        ->assertOk()->assertJsonPath('data.onlineBooking', $expected);
});

it('returns three zero counts for an invalid therapist', function (): void {
    $summary = app(OnlineBookingAnalyticsRepository::class)->summarize(0, Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'));
    expect($summary)->toBe(['total' => 0, 'new_patients' => 0, 'returning_patients' => 0]);
});
