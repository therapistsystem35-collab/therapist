<?php

declare(strict_types=1);

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Actions\CreateBookingBlockAction;
use App\Domains\Booking\Actions\DeleteBookingBlockAction;
use App\Domains\Booking\Actions\SaveWorkingHoursAction;
use App\Domains\Booking\DTO\CreateBookingBlockData;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Booking\Services\BookingBlockImpactService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Filament\Physio\Livewire\PhysioSettingsBookingTab;
use Livewire\Livewire;

require_once __DIR__.'/Support/BookingSetupTestHelpers.php';

beforeEach(fn () => config()->set('booking.enabled', true));

function bookingBlockData(array $overrides = []): CreateBookingBlockData
{
    $v = array_merge([
        'kind' => 'full_day',
        'startDate' => now()->addDays(5)->toDateString(),
        'endDate' => null,
        'startTime' => null,
        'endTime' => null,
        'locationId' => null,
        'label' => null,
    ], $overrides);

    return new CreateBookingBlockData(...$v);
}

// ─── Working hours ─────────────────────────────────────────────────────────

it('saves several ranges per weekday and audits the change', function (): void {
    [$user, , $locations] = bookingSetupTherapist();

    app(SaveWorkingHoursAction::class)->execute($locations[0]->id, [
        1 => [['start' => '14:00', 'end' => '18:00'], ['start' => '09:00', 'end' => '12:30']],
        3 => [['start' => '10:15', 'end' => '11:45'], ['start' => '', 'end' => '']],
    ]);

    $rows = BookingWorkingHours::query()->where('therapist_id', $user->id)->orderBy('weekday')->orderBy('start_time')->get();
    expect($rows)->toHaveCount(3)
        ->and(substr((string) $rows[0]->start_time, 0, 5))->toBe('09:00')
        ->and(substr((string) $rows[1]->start_time, 0, 5))->toBe('14:00')
        ->and($rows[2]->weekday)->toBe(3);

    $log = AuditLog::query()->where('action', 'booking_settings.updated')->latest('id')->firstOrFail();
    expect($log->actor_type)->toBe(AuditActorType::Therapist)
        ->and($log->new_values['section'])->toBe('working_hours');
});

it('replaces the previous ranges of that location only', function (): void {
    [$user, , $locations] = bookingSetupTherapist(2);
    $action = app(SaveWorkingHoursAction::class);
    $action->execute($locations[0]->id, [1 => [['start' => '09:00', 'end' => '12:00']]]);
    $action->execute($locations[1]->id, [2 => [['start' => '09:00', 'end' => '12:00']]]);

    $action->execute($locations[0]->id, [4 => [['start' => '10:00', 'end' => '11:00']]]);

    expect(BookingWorkingHours::query()->where('therapist_location_id', $locations[0]->id)->pluck('weekday')->all())->toBe([4])
        ->and(BookingWorkingHours::query()->where('therapist_location_id', $locations[1]->id)->pluck('weekday')->all())->toBe([2]);
});

it('rejects hours with start not before end', function (string $start, string $end): void {
    [, , $locations] = bookingSetupTherapist();

    $errors = bookingSetupValidationErrors(fn () => app(SaveWorkingHoursAction::class)->execute($locations[0]->id, [
        1 => [['start' => $start, 'end' => $end]],
    ]));

    expect($errors)->toHaveKey('hours');
    expect(BookingWorkingHours::query()->count())->toBe(0);
})->with([
    'end before start' => ['13:00', '09:00'],
    'equal' => ['09:00', '09:00'],
]);

it('rejects overlapping ranges on the same weekday and location but allows touching ones', function (): void {
    [, , $locations] = bookingSetupTherapist();
    $action = app(SaveWorkingHoursAction::class);

    $errors = bookingSetupValidationErrors(fn () => $action->execute($locations[0]->id, [
        2 => [['start' => '09:00', 'end' => '12:00'], ['start' => '11:45', 'end' => '15:00']],
    ]));
    expect($errors['hours'][0])->toContain('overlap');

    $action->execute($locations[0]->id, [
        2 => [['start' => '09:00', 'end' => '12:00'], ['start' => '12:00', 'end' => '15:00']],
    ]);
    expect(BookingWorkingHours::query()->count())->toBe(2);
});

it('allows the same hours on different weekdays and different locations', function (): void {
    [, , $locations] = bookingSetupTherapist(2);
    $action = app(SaveWorkingHoursAction::class);
    $range = [['start' => '09:00', 'end' => '12:00']];

    $action->execute($locations[0]->id, [1 => $range, 2 => $range]);
    $action->execute($locations[1]->id, [1 => $range]);

    expect(BookingWorkingHours::query()->count())->toBe(3);
});

it('rejects times that are not in 15 minute steps or are malformed', function (string $start, string $end): void {
    [, , $locations] = bookingSetupTherapist();

    expect(bookingSetupValidationErrors(fn () => app(SaveWorkingHoursAction::class)->execute($locations[0]->id, [
        1 => [['start' => $start, 'end' => $end]],
    ])))->toHaveKey('hours');
})->with([
    'off step' => ['09:10', '12:00'],
    'garbage' => ['nine', '12:00'],
    'missing end' => ['09:00', ''],
    'past midnight' => ['09:00', '25:00'],
]);

it('rejects an unknown weekday', function (): void {
    [, , $locations] = bookingSetupTherapist();

    expect(bookingSetupValidationErrors(fn () => app(SaveWorkingHoursAction::class)->execute($locations[0]->id, [
        9 => [['start' => '09:00', 'end' => '12:00']],
    ])))->toHaveKey('hours');
});

it('rejects another therapist\'s location and a soft deleted location when saving hours', function (): void {
    [, , $theirs] = bookingSetupTherapist();
    [, $profile] = bookingSetupTherapist();
    $deleted = TherapistLocation::factory()->softDeleted()->create(['therapist_profile_id' => $profile->id]);

    foreach ([$theirs[0]->id, $deleted->id, 424242] as $badId) {
        expect(bookingSetupValidationErrors(fn () => app(SaveWorkingHoursAction::class)->execute($badId, [
            1 => [['start' => '09:00', 'end' => '12:00']],
        ])))->toHaveKey('location');
    }

    expect(BookingWorkingHours::query()->count())->toBe(0);
});

it('copies the first open day to every day in the form and persists only on save', function (): void {
    [$user, , $locations] = bookingSetupTherapist();
    $locationId = $locations[0]->id;

    $component = Livewire::test(PhysioSettingsBookingTab::class)
        ->set("hours.{$locationId}.1", [['start' => '09:00', 'end' => '13:00'], ['start' => '15:00', 'end' => '18:00']])
        ->call('copyToAllDays', $locationId);

    foreach ([0, 1, 2, 3, 4, 5, 6] as $weekday) {
        expect($component->get("hours.{$locationId}.{$weekday}"))->toBe([
            ['start' => '09:00', 'end' => '13:00'],
            ['start' => '15:00', 'end' => '18:00'],
        ]);
    }
    expect(BookingWorkingHours::query()->count())->toBe(0);

    $component->call('saveChanges')->assertHasNoErrors();

    expect(BookingWorkingHours::query()->where('therapist_id', $user->id)->count())->toBe(14);
});

it('applies the Weekdays 9 to 5 preset and closes the weekend', function (): void {
    [$user, , $locations] = bookingSetupTherapist();
    $locationId = $locations[0]->id;

    $component = Livewire::test(PhysioSettingsBookingTab::class)
        ->set("hours.{$locationId}.0", [['start' => '10:00', 'end' => '12:00']])
        ->call('applyWeekdayPreset', $locationId);

    foreach ([1, 2, 3, 4, 5] as $weekday) {
        expect($component->get("hours.{$locationId}.{$weekday}"))->toBe([['start' => '09:00', 'end' => '17:00']]);
    }
    expect($component->get("hours.{$locationId}.6"))->toBe([])
        ->and($component->get("hours.{$locationId}.0"))->toBe([]);

    $component->call('saveChanges')->assertHasNoErrors();

    expect(BookingWorkingHours::query()->where('therapist_id', $user->id)->count())->toBe(5);
});

it('ignores hours sent for a location that is not the therapist\'s, without a server error', function (): void {
    [, , $theirs] = bookingSetupTherapist();
    bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->set("hours.{$theirs[0]->id}.1", [['start' => '09:00', 'end' => '12:00']])
        ->call('saveChanges')
        ->assertHasNoErrors();

    expect(BookingWorkingHours::query()->count())->toBe(0);
});

// ─── Blocks ────────────────────────────────────────────────────────────────

it('creates a full day block for all locations and audits it', function (): void {
    [$user] = bookingSetupTherapist();

    $block = app(CreateBookingBlockAction::class)->execute(bookingBlockData(['label' => 'Conference']));

    expect($block->therapist_id)->toBe($user->id)
        ->and($block->therapist_location_id)->toBeNull()
        ->and($block->start_date->toDateString())->toBe($block->end_date->toDateString())
        ->and($block->start_time)->toBeNull()
        ->and($block->label)->toBe('Conference');

    $log = AuditLog::query()->where('action', 'booking_block.created')->firstOrFail();
    expect($log->actor_type)->toBe(AuditActorType::Therapist)
        ->and($log->entity_id)->toBe($block->id)
        ->and($log->new_values['label'])->toBe('Conference');
});

it('creates a block for one location, a date range and a partial day', function (): void {
    [, , $locations] = bookingSetupTherapist();
    $action = app(CreateBookingBlockAction::class);

    $one = $action->execute(bookingBlockData(['locationId' => $locations[0]->id]));
    $range = $action->execute(bookingBlockData([
        'kind' => 'range', 'startDate' => now()->addDays(10)->toDateString(), 'endDate' => now()->addDays(20)->toDateString(),
    ]));
    $partial = $action->execute(bookingBlockData([
        'kind' => 'partial', 'startDate' => now()->addDays(3)->toDateString(), 'startTime' => '13:00', 'endTime' => '15:30',
    ]));

    expect($one->therapist_location_id)->toBe($locations[0]->id)
        ->and($range->end_date->toDateString())->toBe(now()->addDays(20)->toDateString())
        ->and(substr((string) $partial->start_time, 0, 5))->toBe('13:00')
        ->and(substr((string) $partial->end_time, 0, 5))->toBe('15:30');
});

it('refuses blocks in the past', function (array $overrides, string $errorKey): void {
    bookingSetupTherapist();

    $errors = bookingSetupValidationErrors(fn () => app(CreateBookingBlockAction::class)->execute(bookingBlockData($overrides)));

    expect($errors)->toHaveKey($errorKey);
    expect(BookingBlock::query()->count())->toBe(0);
})->with([
    'yesterday' => [fn () => ['startDate' => now()->subDay()->toDateString()], 'start_date'],
    'range starting in the past' => [fn () => ['kind' => 'range', 'startDate' => now()->subDays(2)->toDateString(), 'endDate' => now()->addDays(2)->toDateString()], 'start_date'],
    'range entirely past' => [fn () => ['kind' => 'range', 'startDate' => now()->subDays(5)->toDateString(), 'endDate' => now()->subDays(2)->toDateString()], 'start_date'],
]);

it('refuses invalid block shapes', function (array $overrides, string $errorKey): void {
    bookingSetupTherapist();

    expect(bookingSetupValidationErrors(fn () => app(CreateBookingBlockAction::class)->execute(bookingBlockData($overrides))))
        ->toHaveKey($errorKey);
})->with([
    'end before start' => [fn () => ['kind' => 'range', 'startDate' => now()->addDays(8)->toDateString(), 'endDate' => now()->addDays(4)->toDateString()], 'end_date'],
    'partial without times' => [fn () => ['kind' => 'partial'], 'start_time'],
    'partial end before start' => [fn () => ['kind' => 'partial', 'startTime' => '15:00', 'endTime' => '13:00'], 'end_time'],
    'unknown kind' => [fn () => ['kind' => 'forever'], 'kind'],
    'bad date' => [fn () => ['startDate' => 'soon'], 'start_date'],
    'label too long' => [fn () => ['label' => str_repeat('x', 101)], 'label'],
    'range over a year' => [fn () => ['kind' => 'range', 'endDate' => now()->addDays(5 + 400)->toDateString()], 'end_date'],
]);

it('refuses a partial day block whose time already passed today', function (): void {
    bookingSetupTherapist();
    $tz = config('app.timezone');
    Carbon\Carbon::setTestNow(Carbon\Carbon::parse('2026-10-10 15:00:00', $tz));

    $errors = bookingSetupValidationErrors(fn () => app(CreateBookingBlockAction::class)->execute(bookingBlockData([
        'kind' => 'partial', 'startDate' => '2026-10-10', 'startTime' => '09:00', 'endTime' => '10:00',
    ])));

    expect($errors)->toHaveKey('end_time');
    Carbon\Carbon::setTestNow();
});

it('rejects another therapist\'s location and a soft deleted location on a block', function (): void {
    [, , $theirs] = bookingSetupTherapist();
    [, $profile] = bookingSetupTherapist();
    $deleted = TherapistLocation::factory()->softDeleted()->create(['therapist_profile_id' => $profile->id]);

    foreach ([$theirs[0]->id, $deleted->id, 'x'] as $badId) {
        expect(bookingSetupValidationErrors(fn () => app(CreateBookingBlockAction::class)->execute(bookingBlockData(['locationId' => $badId]))))
            ->toHaveKey('block_location_id');
    }
    expect(BookingBlock::query()->count())->toBe(0);
});

it('deletes a block and audits it, and refuses another therapist\'s block', function (): void {
    $foreign = BookingBlock::factory()->create();
    [$user] = bookingSetupTherapist();
    $mine = app(CreateBookingBlockAction::class)->execute(bookingBlockData());

    expect(bookingSetupValidationErrors(fn () => app(DeleteBookingBlockAction::class)->execute($foreign->id)))->toHaveKey('block');
    expect($foreign->fresh())->not->toBeNull();

    app(DeleteBookingBlockAction::class)->execute($mine->id);

    expect(BookingBlock::query()->whereKey($mine->id)->exists())->toBeFalse();
    $log = AuditLog::query()->where('action', 'booking_block.deleted')->firstOrFail();
    expect($log->actor_type)->toBe(AuditActorType::Therapist)->and($log->user_id)->toBe($user->id);
});

it('hides past blocks from the list but keeps them in the database', function (): void {
    [$user] = bookingSetupTherapist();
    $past = BookingBlock::factory()->create([
        'therapist_id' => $user->id, 'start_date' => now()->subDays(10)->toDateString(), 'end_date' => now()->subDays(8)->toDateString(),
        'start_time' => null, 'end_time' => null, 'therapist_location_id' => null, 'label' => 'Old trip',
    ]);
    $future = app(CreateBookingBlockAction::class)->execute(bookingBlockData(['label' => 'Next trip']));

    Livewire::test(PhysioSettingsBookingTab::class)
        ->assertSee('Next trip')
        ->assertDontSee('Old trip');

    expect(BookingBlock::query()->whereKey($past->id)->exists())->toBeTrue()
        ->and($future->exists)->toBeTrue();
});

it('lists scheduled appointments and pending requests in the block range and changes none of them', function (): void {
    [$user, $profile, $locations] = bookingSetupTherapist(2);
    $date = now()->addDays(6)->toDateString();
    $patient = Patient::factory()->create(['therapist_id' => $user->id]);

    $inRange = AppointmentSchedule::factory()->create([
        'therapist_id' => $user->id, 'patient_id' => $patient->id, 'date' => $date, 'time' => '10:00:00', 'duration' => 60,
        'status' => AppointmentStatus::Scheduled->value, 'therapist_location_id' => $locations[0]->id,
    ]);
    $otherLocation = AppointmentSchedule::factory()->create([
        'therapist_id' => $user->id, 'patient_id' => $patient->id, 'date' => $date, 'time' => '11:00:00', 'duration' => 60,
        'status' => AppointmentStatus::Scheduled->value, 'therapist_location_id' => $locations[1]->id,
    ]);
    $cancelled = AppointmentSchedule::factory()->create([
        'therapist_id' => $user->id, 'patient_id' => $patient->id, 'date' => $date, 'time' => '12:00:00',
        'status' => AppointmentStatus::Cancelled->value, 'therapist_location_id' => $locations[0]->id,
    ]);
    $outOfRange = AppointmentSchedule::factory()->create([
        'therapist_id' => $user->id, 'patient_id' => $patient->id, 'date' => now()->addDays(30)->toDateString(), 'time' => '10:00:00',
        'status' => AppointmentStatus::Scheduled->value, 'therapist_location_id' => $locations[0]->id,
    ]);
    $pending = BookingRequest::factory()->create([
        'therapist_id' => $user->id, 'therapist_location_id' => $locations[0]->id, 'date' => $date, 'start_time' => '14:00:00',
    ]);

    $appointmentsBefore = AppointmentSchedule::query()->orderBy('id')->get()->toArray();
    $requestsBefore = BookingRequest::query()->orderBy('id')->get()->map->getAttributes()->all();

    $preview = app(BookingBlockImpactService::class)->preview($user, bookingBlockData([
        'startDate' => $date, 'locationId' => $locations[0]->id,
    ]));
    app(CreateBookingBlockAction::class)->execute(bookingBlockData(['startDate' => $date, 'locationId' => $locations[0]->id]));

    expect($preview['appointments'])->toHaveCount(1)
        ->and($preview['appointments'][0]['time'])->toBe('10:00')
        ->and($preview['appointments'][0]['patient'])->toBe($patient->fullName())
        ->and($preview['requests'])->toHaveCount(1)
        ->and($preview['requests'][0]['time'])->toBe('14:00');

    $allLocations = app(BookingBlockImpactService::class)->preview($user, bookingBlockData(['startDate' => $date]));
    expect($allLocations['appointments'])->toHaveCount(2);

    expect(AppointmentSchedule::query()->orderBy('id')->get()->toArray())->toBe($appointmentsBefore)
        ->and(BookingRequest::query()->orderBy('id')->get()->map->getAttributes()->all())->toBe($requestsBefore);
});

it('only lists appointments that overlap a partial day block', function (): void {
    [$user, , $locations] = bookingSetupTherapist();
    $date = now()->addDays(6)->toDateString();
    $patient = Patient::factory()->create(['therapist_id' => $user->id]);
    foreach (['09:00:00', '13:30:00', '16:00:00'] as $time) {
        AppointmentSchedule::factory()->create([
            'therapist_id' => $user->id, 'patient_id' => $patient->id, 'date' => $date, 'time' => $time, 'duration' => 60,
            'status' => AppointmentStatus::Scheduled->value, 'therapist_location_id' => $locations[0]->id,
        ]);
    }

    $preview = app(BookingBlockImpactService::class)->preview($user, bookingBlockData([
        'kind' => 'partial', 'startDate' => $date, 'startTime' => '13:00', 'endTime' => '15:00',
    ]));

    expect(array_column($preview['appointments'], 'time'))->toBe(['13:30']);
});

it('shows the warning in the tab and creates the block only after confirming', function (): void {
    [$user, , $locations] = bookingSetupTherapist();
    $date = now()->addDays(6)->toDateString();
    $patient = Patient::factory()->create(['therapist_id' => $user->id]);
    AppointmentSchedule::factory()->create([
        'therapist_id' => $user->id, 'patient_id' => $patient->id, 'date' => $date, 'time' => '10:00:00', 'duration' => 60,
        'status' => AppointmentStatus::Scheduled->value, 'therapist_location_id' => $locations[0]->id,
    ]);
    BookingRequest::factory()->create(['therapist_id' => $user->id, 'therapist_location_id' => $locations[0]->id, 'date' => $date, 'full_name' => 'Waiting Person']);

    $component = Livewire::test(PhysioSettingsBookingTab::class)
        ->set('blockForm.start_date', $date)
        ->call('submitBlock')
        ->assertSee('You already have appointments in this time.')
        ->assertSee('Waiting Person')
        ->assertSee('Keep them and add the block')
        ->assertSee('Reject all')
        ->assertDontSee('Reject all with message');

    expect(BookingBlock::query()->count())->toBe(0);

    $component->call('confirmBlock')->assertHasNoErrors();

    expect(BookingBlock::query()->count())->toBe(1)
        ->and(AppointmentSchedule::query()->where('status', AppointmentStatus::Scheduled->value)->count())->toBe(1);
});

it('saves a block straight away when there is nothing in the way', function (): void {
    bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->set('blockForm.start_date', now()->addDays(9)->toDateString())
        ->call('submitBlock')
        ->assertHasNoErrors();

    expect(BookingBlock::query()->count())->toBe(1);
});
