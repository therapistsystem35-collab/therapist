<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Services\BookingCapacityProbeService;
use App\Filament\Physio\Livewire\AppointmentBookingModal;
use Livewire\Livewire;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

function manualDraft(int $locationId, string $date = '2026-11-04', string $hour = '10', string $minute = '00', string $period = 'AM', string $guest = 'Walk In Person'): array
{
    return [
        'newDate' => $date, 'newTimeHour' => $hour, 'newTimeMinute' => $minute, 'newTimePeriod' => $period,
        'newDuration' => '45', 'newType' => 'followup', 'newLocationType' => 'clinic',
        'newTherapistLocationId' => (string) $locationId, 'newNotes' => '',
        'newPatient' => $guest, 'selectedPatientId' => 0, 'selectedPatientLabel' => '',
    ];
}















it('does not count the appointment being edited against itself', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $own = availabilityAppointment($therapist, $location, '2026-11-04', '10:00', 45);

    expect(app(BookingCapacityProbeService::class)->probe($therapist->id, $location->id, '2026-11-04', '10:00', 45, $own->id))->toBeNull()
        ->and(app(BookingCapacityProbeService::class)->probe($therapist->id, $location->id, '2026-11-04', '10:00', 45, null))->not->toBeNull();
});

it('stays silent when booking is off with nothing waiting, the flag is off, or the location is not offered', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00', 45);
    $probe = fn () => app(BookingCapacityProbeService::class)->probe($therapist->id, $location->id, '2026-11-04', '10:00', 45);

    expect($probe())->not->toBeNull();

    BookingLocationSettings::query()->update(['offered' => false]);
    expect($probe())->toBeNull();
    BookingLocationSettings::query()->update(['offered' => true]);

    // Booking off and no request waiting: no place is promised to anyone.
    BookingSettings::query()->update(['enabled' => false]);
    expect($probe())->toBeNull();

    // Booking off with a request still waiting (edge 11): probed as when booking is on (B2).
    App\Domains\Booking\Models\BookingRequest::factory()->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => $location->id, 'date' => '2026-11-20',
        'start_time' => '10:00:00', 'status' => 'pending', 'expires_at' => now()->addDay(),
    ]);
    expect($probe())->not->toBeNull();
    App\Domains\Booking\Models\BookingRequest::query()->delete();
    BookingSettings::query()->update(['enabled' => true]);

    config()->set('booking.enabled', false);
    expect($probe())->toBeNull();
});

it('ignores cancelled appointments and expired holds', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00', 45, ['status' => 'cancelled']);
    App\Domains\Booking\Models\BookingRequest::factory()->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => $location->id, 'date' => '2026-11-04',
        'start_time' => '10:00:00', 'status' => 'pending', 'expires_at' => now()->subMinute(),
    ]);

    expect(app(BookingCapacityProbeService::class)->probe($therapist->id, $location->id, '2026-11-04', '10:00', 45))->toBeNull();
});


