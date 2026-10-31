<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Actions\CreateBookingBlockAction;
use App\Domains\Booking\DTO\CreateBookingBlockData;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingBlockImpactService;
use App\Domains\Patients\Models\Patient;
use App\Filament\Physio\Livewire\PhysioSettingsBookingTab;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

require_once __DIR__.'/Support/AvailabilityTestHelpers.php';
require_once __DIR__.'/Support/BookingSetupTestHelpers.php';

/*
| A block with times that spans several dates is one stretch from its start date and time to its end
| date and time (spec 5.2): Monday 9 Nov 14:00 to Wednesday 11 Nov 10:00 is Monday afternoon, all of
| Tuesday and Wednesday morning. A block on one date keeps its hours on that date. Now is Monday 2 Nov.
*/

beforeEach(function (): void {
    config()->set('booking.enabled', true);
    $this->travelTo(CarbonImmutable::parse('2026-11-02 08:00', 'Asia/Beirut'));
});

function timedBlockData(array $overrides = []): CreateBookingBlockData
{
    return new CreateBookingBlockData(...array_merge([
        'kind' => CreateBookingBlockData::KIND_PARTIAL,
        'startDate' => '2026-11-09',
        'endDate' => '2026-11-11',
        'startTime' => '14:00',
        'endTime' => '10:00',
        'locationId' => null,
        'label' => null,
    ], $overrides));
}

// ─── The engine ────────────────────────────────────────────────────────────

it('blocks Monday afternoon, all of Tuesday and Wednesday morning for a block from Monday 14:00 to Wednesday 10:00', function (): void {
    [$user, , [$loc]] = availabilityScenario();
    availabilityHours($user, $loc, [1, 2, 3, 4], '09:00', '17:00');
    // An existing row of that shape is read the same way: nothing is rewritten.
    BookingBlock::factory()->create([
        'therapist_id' => $user->id, 'therapist_location_id' => null,
        'start_date' => '2026-11-09', 'end_date' => '2026-11-11', 'start_time' => '14:00:00', 'end_time' => '10:00:00',
    ]);

    expect(availabilityTimes($user, $loc, '2026-11-09'))->toBe(['09:00', '09:30', '10:00', '10:30', '11:00', '11:30', '12:00', '12:30', '13:00'])
        ->and(availabilityTimes($user, $loc, '2026-11-10'))->toBe([])
        ->and(availabilityTimes($user, $loc, '2026-11-11'))->toBe(['10:00', '10:30', '11:00', '11:30', '12:00', '12:30', '13:00', '13:30', '14:00', '14:30', '15:00', '15:30', '16:00'])
        ->and(availabilityTimes($user, $loc, '2026-11-12'))->toHaveCount(15)
        ->and(app(App\Domains\Booking\Interface\Services\IAvailabilityService::class)->availableDates($user->id, $loc->id, App\Domains\Booking\Enums\BookingPatientType::New, '2026-11-09', '2026-11-12'))
        ->toBe(['2026-11-09', '2026-11-11', '2026-11-12']);
});

it('keeps a block on one date to its hours on that date', function (): void {
    [$user, , [$loc]] = availabilityScenario();
    availabilityHours($user, $loc, [1, 2], '09:00', '12:00');
    BookingBlock::factory()->create([
        'therapist_id' => $user->id, 'therapist_location_id' => null,
        'start_date' => '2026-11-09', 'end_date' => '2026-11-09', 'start_time' => '10:00:00', 'end_time' => '11:00:00',
    ]);

    expect(availabilityTimes($user, $loc, '2026-11-09'))->toBe(['09:00', '11:00'])
        ->and(availabilityTimes($user, $loc, '2026-11-10'))->toBe(['09:00', '09:30', '10:00', '10:30', '11:00']);
});

// ─── Schema ────────────────────────────────────────────────────────────────

it('stores an end time before the start time only when the block ends on a later date, and rolls back without touching rows', function (): void {
    [$user] = availabilityScenario();
    $row = ['therapist_id' => $user->id, 'therapist_location_id' => null, 'start_time' => '14:00:00', 'end_time' => '10:00:00'];

    $across = BookingBlock::query()->create($row + ['start_date' => '2026-11-09', 'end_date' => '2026-11-11']);

    expect(fn () => Illuminate\Support\Facades\DB::transaction(fn () => BookingBlock::query()->create($row + ['start_date' => '2026-11-09', 'end_date' => '2026-11-09'])))
        ->toThrow(Illuminate\Database\QueryException::class);

    $migration = require database_path('migrations/2026_10_31_200001_allow_timed_booking_blocks_across_dates.php');
    $migration->down();
    $migration->up();

    expect($across->fresh()?->end_date->toDateString())->toBe('2026-11-11');
});

// ─── Validator and saving ──────────────────────────────────────────────────

it('saves a timed block across dates with both of its ends', function (): void {
    bookingSetupTherapist();

    $block = app(CreateBookingBlockAction::class)->execute(timedBlockData());

    expect($block->start_date->toDateString())->toBe('2026-11-09')
        ->and($block->end_date->toDateString())->toBe('2026-11-11')
        ->and(substr((string) $block->start_time, 0, 5))->toBe('14:00')
        ->and(substr((string) $block->end_time, 0, 5))->toBe('10:00');
});

it('refuses a timed block that ends on an earlier date than it starts', function (): void {
    bookingSetupTherapist();

    $errors = bookingSetupValidationErrors(fn () => app(CreateBookingBlockAction::class)->execute(timedBlockData([
        'startDate' => '2026-11-11', 'endDate' => '2026-11-09', 'startTime' => '10:00', 'endTime' => '14:00',
    ])));

    expect($errors)->toHaveKey('end_date')
        ->and(BookingBlock::query()->count())->toBe(0);
});

it('still needs the end time after the start time on one date, with or without the end date filled in', function (?string $endDate): void {
    bookingSetupTherapist();

    $errors = bookingSetupValidationErrors(fn () => app(CreateBookingBlockAction::class)->execute(timedBlockData([
        'startDate' => '2026-11-09', 'endDate' => $endDate, 'startTime' => '14:00', 'endTime' => '10:00',
    ])));

    expect($errors)->toHaveKey('end_time')
        ->and(BookingBlock::query()->count())->toBe(0);
})->with(['no end date' => [null], 'the same date' => ['2026-11-09']]);

it('ignores an end date on a one day block', function (): void {
    bookingSetupTherapist();

    $block = app(CreateBookingBlockAction::class)->execute(timedBlockData(['kind' => CreateBookingBlockData::KIND_FULL_DAY, 'startTime' => null, 'endTime' => null]));

    expect($block->end_date->toDateString())->toBe('2026-11-09')->and($block->start_time)->toBeNull();
});

// ─── Impact preview ────────────────────────────────────────────────────────

it('lists what the whole stretch runs into, and nothing outside it', function (): void {
    [$user, , $locations] = bookingSetupTherapist();
    $patient = Patient::factory()->create(['therapist_id' => $user->id]);

    foreach ([['2026-11-09', '13:00:00'], ['2026-11-09', '15:00:00'], ['2026-11-10', '09:00:00'], ['2026-11-11', '09:30:00'], ['2026-11-11', '10:00:00']] as [$date, $time]) {
        AppointmentSchedule::factory()->create([
            'therapist_id' => $user->id, 'patient_id' => $patient->id, 'date' => $date, 'time' => $time, 'duration' => 60,
            'status' => AppointmentStatus::Scheduled->value, 'therapist_location_id' => $locations[0]->id,
        ]);
    }
    BookingRequest::factory()->create(['therapist_id' => $user->id, 'therapist_location_id' => $locations[0]->id, 'date' => '2026-11-10', 'start_time' => '18:00:00', 'duration_min' => 60]);
    BookingRequest::factory()->create(['therapist_id' => $user->id, 'therapist_location_id' => $locations[0]->id, 'date' => '2026-11-11', 'start_time' => '11:00:00', 'duration_min' => 60]);

    $preview = app(BookingBlockImpactService::class)->preview($user, timedBlockData());

    // 13:00 to 14:00 on Monday ends as the block starts; 10:00 on Wednesday starts as it ends.
    expect(array_map(fn (array $a): string => $a['date'].' '.$a['time'], $preview['appointments']))
        ->toBe(['2026-11-09 15:00', '2026-11-10 09:00', '2026-11-11 09:30'])
        ->and(array_map(fn (array $r): string => $r['date'].' '.$r['time'], $preview['requests']))->toBe(['2026-11-10 18:00']);
});

// ─── Booking tab ───────────────────────────────────────────────────────────

it('adds a timed block across dates from the Booking tab and lists it as one stretch', function (): void {
    [$user] = bookingSetupTherapist();
    App\Domains\Booking\Models\BookingSettings::factory()->create(['therapist_id' => $user->id]);

    Livewire::test(PhysioSettingsBookingTab::class)
        ->set('blockForm.kind', 'partial')
        ->assertSee('End date')
        ->assertSee('everything from the start time on the first day to the end time on the last day is blocked')
        ->set('blockForm.start_date', '2026-11-09')
        ->set('blockForm.start_time', '14:00')
        ->set('blockForm.end_date', '2026-11-11')
        ->set('blockForm.end_time', '10:00')
        ->call('submitBlock')
        ->assertHasNoErrors()
        ->assertSee('Mon 9 Nov 2026, 14:00 to Wed 11 Nov 2026, 10:00');

    $block = BookingBlock::query()->sole();

    expect($block->start_date->toDateString())->toBe('2026-11-09')
        ->and($block->end_date->toDateString())->toBe('2026-11-11');
});
