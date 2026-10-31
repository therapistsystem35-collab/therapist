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

it('saves normally when nothing is exceeded', function (): void {
    [$therapist, [$location]] = acceptSetUp();

    Livewire::test(AppointmentBookingModal::class)
        ->call('saveAppointmentFromClient', manualDraft($location->id))
        ->assertSet('capacityWarning', null);

    expect(AppointmentSchedule::query()->count())->toBe(1);
});

it('does not warn for an unverified waiting request: it takes no place (decision 1)', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    Livewire::test(AppointmentBookingModal::class)
        ->call('saveAppointmentFromClient', manualDraft($location->id))
        ->assertSet('capacityWarning', null);

    expect(AppointmentSchedule::query()->count())->toBe(1)
        ->and(app(App\Domains\Booking\Services\BookingRequestSheetService::class)->conflictFor($request->refresh()))->toBe('slot');
});

it('warns instead of saving when the slot is full of held requests and "Save anyway" saves it (edge 3, codes on)', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    config()->set('booking.otp_enabled', true);
    createRequestPhone($therapist, '71 123 456', otpVerified: true);
    $request = createRequestSubmit($therapist, $location)->request;

    $modal = Livewire::test(AppointmentBookingModal::class)
        ->call('saveAppointmentFromClient', manualDraft($location->id));

    $modal->assertNotSet('capacityWarning', null)
        ->assertSee('This time is already full for online booking.')
        ->assertSee('1 waiting request')
        ->assertSee('Save anyway');
    expect(AppointmentSchedule::query()->count())->toBe(0);

    $modal->call('saveAppointmentAnyway')->assertSet('capacityWarning', null);

    expect(AppointmentSchedule::query()->count())->toBe(1);

    // The waiting request now shows as a conflict and cannot be accepted.
    expect(app(App\Domains\Booking\Services\BookingRequestSheetService::class)->conflictFor($request->refresh()))->toBe('slot');
});

it('warns when another appointment already fills the capacity and never blocks', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00', 45);

    $modal = Livewire::test(AppointmentBookingModal::class)->call('saveAppointmentFromClient', manualDraft($location->id));
    $modal->assertSee('1 appointment');
    $modal->call('dismissCapacityWarning')->assertSet('capacityWarning', null);

    expect(AppointmentSchedule::query()->count())->toBe(1);

    $modal->call('saveAppointmentFromClient', manualDraft($location->id))->call('saveAppointmentAnyway');

    expect(AppointmentSchedule::query()->count())->toBe(2);
});

it('asks again for the next save after "Save anyway"', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00', 45);

    $modal = Livewire::test(AppointmentBookingModal::class);
    $modal->call('saveAppointmentFromClient', manualDraft($location->id))->call('saveAppointmentAnyway');
    $modal->call('saveAppointmentFromClient', manualDraft($location->id, guest: 'Another Walk In'))->assertNotSet('capacityWarning', null);

    expect(AppointmentSchedule::query()->count())->toBe(2);
});

it('does not warn at a free time', function (): void {
    [$therapist, [$a, $b]] = acceptSetUp(capacities: [1, 1]);
    availabilityAppointment($therapist, $a, '2026-11-04', '10:00', 45);

    Livewire::test(AppointmentBookingModal::class)
        ->call('saveAppointmentFromClient', manualDraft($a->id, hour: '2', period: 'PM'))
        ->assertSet('capacityWarning', null);

    expect(AppointmentSchedule::query()->count())->toBe(2);
});

it('counts capacity at every moment, so a capacity 2 location warns only on the third overlap', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [2]);
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00', 45);

    $modal = Livewire::test(AppointmentBookingModal::class);
    $modal->call('saveAppointmentFromClient', manualDraft($location->id))->assertSet('capacityWarning', null);

    $modal->call('saveAppointmentFromClient', manualDraft($location->id, guest: 'Third Person'))->assertNotSet('capacityWarning', null);
});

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

it('warns when booking is switched off and a held request would be pushed over capacity (spec 10.13, edge 11)', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    config()->set('booking.otp_enabled', true);
    createRequestPhone($therapist, '71 123 456', otpVerified: true);
    createRequestSubmit($therapist, $location);
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => false]);

    Livewire::test(AppointmentBookingModal::class)
        ->call('saveAppointmentFromClient', manualDraft($location->id))
        ->assertNotSet('capacityWarning', null)
        ->assertSee('1 waiting request')
        ->assertSee('Save anyway');

    expect(AppointmentSchedule::query()->count())->toBe(0);
});
