<?php

declare(strict_types=1);

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Domains\Booking\Actions\SaveLocationSettingsAction;
use App\Domains\Booking\Actions\UpdateBookingSettingsAction;
use App\Domains\Booking\DTO\UpdateBookingSettingsData;
use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Booking\Repositories\BookingSettingsRepository;
use App\Domains\Booking\Services\BookingSetupService;
use App\Domains\Users\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

require_once __DIR__.'/Support/BookingSetupTestHelpers.php';

function bookingSettingsData(array $overrides = []): UpdateBookingSettingsData
{
    $v = array_merge([
        'enabled' => false,
        'newDurationMin' => 60,
        'returningDurationMin' => 45,
        'bufferMin' => 0,
        'minNoticeHours' => 3,
        'horizonDays' => 30,
        'cancelCutoffHours' => 12,
        'maxUpcomingBookings' => 2,
        'notifyEmail' => true,
    ], $overrides);

    return new UpdateBookingSettingsData(...$v);
}

it('creates exactly one settings row with the spec defaults on first access', function (): void {
    [$user] = bookingSetupTherapist();

    $service = app(BookingSetupService::class);
    $first = $service->bootstrap($user);
    $second = $service->bootstrap($user);

    expect(BookingSettings::query()->where('therapist_id', $user->id)->count())->toBe(1)
        ->and($second->id)->toBe($first->id)
        ->and($first->enabled)->toBeFalse()
        ->and($first->new_duration_min)->toBe(60)
        ->and($first->returning_duration_min)->toBe(45)
        ->and($first->buffer_min)->toBe(0)
        ->and($first->slot_step_min)->toBeNull()
        ->and($first->min_notice_hours)->toBe(3)
        ->and($first->horizon_days)->toBe(30)
        ->and($first->daily_cap)->toBeNull()
        ->and($first->response_window_hours)->toBe(12)
        ->and($first->cancel_cutoff_hours)->toBe(12)
        // strike_limit is gone from the model (missed visits never block); the column stays in the table.
        ->and($first->getFillable())->not->toContain('strike_limit')
        ->and($first->getCasts())->not->toHaveKey('strike_limit')
        ->and($first->max_upcoming_per_phone)->toBe(2)
        ->and($first->notify_email)->toBeTrue()
        ->and($first->slug)->toMatch('/^[a-z]+(?:-[a-z]+)*-[0-9]{8}$/');
});

it('repository returns the existing row instead of creating a second', function (): void {
    [$user] = bookingSetupTherapist();
    $repo = app(BookingSettingsRepository::class);

    $a = $repo->getOrCreate($user->id, 'first-slug');
    $b = $repo->getOrCreate($user->id, 'other-slug');

    expect($b->id)->toBe($a->id)->and($b->slug)->toBe('first-slug');
});

it('offers every location on first access and leaves later locations not offered', function (): void {
    [$user, $profile, $locations] = bookingSetupTherapist(2);
    app(BookingSetupService::class)->bootstrap($user);

    expect(BookingLocationSettings::query()->where('offered', true)->count())->toBe(2);

    $late = App\Domains\Therapists\Models\TherapistLocation::factory()->create(['therapist_profile_id' => $profile->id]);
    app(BookingSetupService::class)->bootstrap($user);

    expect(BookingLocationSettings::query()->where('therapist_location_id', $late->id)->value('offered'))->toBeFalse();
});

it('saves general settings and audits changed fields with actor type therapist', function (): void {
    [$user] = bookingSetupTherapist();

    app(UpdateBookingSettingsAction::class)->execute(bookingSettingsData([
        'newDurationMin' => 50,
        'bufferMin' => 10,
    ]));

    $settings = BookingSettings::query()->where('therapist_id', $user->id)->firstOrFail();
    expect($settings->new_duration_min)->toBe(50)
        ->and($settings->buffer_min)->toBe(10);

    $log = AuditLog::query()->where('action', 'booking_settings.updated')->latest('id')->firstOrFail();
    expect($log->actor_type)->toBe(AuditActorType::Therapist)
        ->and($log->user_id)->toBe($user->id)
        ->and($log->old_values)->toMatchArray(['new_duration_min' => 60, 'buffer_min' => 0])
        ->and($log->new_values)->toMatchArray(['new_duration_min' => 50, 'buffer_min' => 10])
        ->and($log->new_values)->not->toHaveKey('strike_limit');
});

it('never touches the settings the tab no longer shows (T15)', function (): void {
    [$user] = bookingSetupTherapist();
    $settings = app(BookingSetupService::class)->bootstrap($user);
    $settings->forceFill(['daily_cap' => 5, 'response_window_hours' => 48, 'slot_step_min' => 15])->save();

    app(UpdateBookingSettingsAction::class)->execute(bookingSettingsData(['newDurationMin' => 50]));

    expect($settings->refresh()->only(['daily_cap', 'response_window_hours', 'slot_step_min', 'new_duration_min']))
        ->toBe(['daily_cap' => 5, 'response_window_hours' => 48, 'slot_step_min' => 15, 'new_duration_min' => 50])
        ->and(array_keys(bookingSettingsData()->toAttributes()))->not->toContain('daily_cap', 'strike_limit', 'response_window_hours', 'slot_step_min', 'intake_enabled');
});

it('writes no audit event when nothing changed', function (): void {
    bookingSetupTherapist();

    app(UpdateBookingSettingsAction::class)->execute(bookingSettingsData());

    expect(AuditLog::query()->where('action', 'booking_settings.updated')->count())->toBe(0);
});

it('rejects out of range settings with a message on the field', function (string $field, mixed $value, string $errorKey): void {
    bookingSetupTherapist();

    $errors = bookingSetupValidationErrors(
        fn () => app(UpdateBookingSettingsAction::class)->execute(bookingSettingsData([$field => $value])),
    );

    expect($errors)->toHaveKey($errorKey);
    expect(AuditLog::query()->where('action', 'booking_settings.updated')->count())->toBe(0);
})->with([
    'new session too short' => ['newDurationMin', 10, 'new_duration_min'],
    'new session too long' => ['newDurationMin', 185, 'new_duration_min'],
    'new session off step' => ['newDurationMin', 62, 'new_duration_min'],
    'returning session too short' => ['returningDurationMin', 10, 'returning_duration_min'],
    'returning session off step' => ['returningDurationMin', 47, 'returning_duration_min'],
    'buffer too high' => ['bufferMin', 61, 'buffer_min'],
    'buffer negative' => ['bufferMin', -1, 'buffer_min'],
    'notice too high' => ['minNoticeHours', 73, 'min_notice_hours'],
    'horizon zero' => ['horizonDays', 0, 'horizon_days'],
    'horizon too high' => ['horizonDays', 91, 'horizon_days'],
    'cancel cutoff too high' => ['cancelCutoffHours', 73, 'cancel_cutoff_hours'],
    'upcoming bookings zero' => ['maxUpcomingBookings', 0, 'max_upcoming_per_phone'],
    'upcoming bookings eleven' => ['maxUpcomingBookings', 11, 'max_upcoming_per_phone'],
]);

it('accepts the boundary values of every range', function (): void {
    [$user] = bookingSetupTherapist();

    app(UpdateBookingSettingsAction::class)->execute(bookingSettingsData([
        'newDurationMin' => 180, 'returningDurationMin' => 15, 'bufferMin' => 60,
        'minNoticeHours' => 72, 'horizonDays' => 90, 'cancelCutoffHours' => 0, 'maxUpcomingBookings' => 10,
    ]));

    expect(BookingSettings::query()->where('therapist_id', $user->id)->value('horizon_days'))->toBe(90)
        ->and(BookingSettings::query()->where('therapist_id', $user->id)->value('max_upcoming_per_phone'))->toBe(10);

    app(UpdateBookingSettingsAction::class)->execute(bookingSettingsData(['maxUpcomingBookings' => 1]));

    expect(BookingSettings::query()->where('therapist_id', $user->id)->value('max_upcoming_per_phone'))->toBe(1);
});

it('refuses to enable booking with no offered location', function (): void {
    [$user] = bookingSetupTherapist();
    app(BookingSetupService::class)->bootstrap($user);
    BookingLocationSettings::query()->update(['offered' => false]);

    $errors = bookingSetupValidationErrors(
        fn () => app(UpdateBookingSettingsAction::class)->execute(bookingSettingsData(['enabled' => true])),
    );

    expect($errors)->toHaveKey('enabled')
        ->and($errors['enabled'][0])->toContain('Offer at least one location');
    expect(BookingSettings::query()->where('therapist_id', $user->id)->value('enabled'))->toBeFalse();
});

it('refuses to enable booking when an offered location has no working hours and names it', function (): void {
    [$user, , $locations] = bookingSetupTherapist(2);
    app(BookingSetupService::class)->bootstrap($user);
    BookingWorkingHours::factory()->create([
        'therapist_id' => $user->id,
        'therapist_location_id' => $locations[0]->id,
        'weekday' => 1, 'start_time' => '09:00:00', 'end_time' => '12:00:00',
    ]);

    $errors = bookingSetupValidationErrors(
        fn () => app(UpdateBookingSettingsAction::class)->execute(bookingSettingsData(['enabled' => true])),
    );

    expect($errors['enabled'][0])->toContain('Clinic 2')->not->toContain('Clinic 1');
});

it('enables booking once an offered location has hours', function (): void {
    [$user, , $locations] = bookingSetupTherapist();
    app(BookingSetupService::class)->bootstrap($user);
    BookingWorkingHours::factory()->create([
        'therapist_id' => $user->id,
        'therapist_location_id' => $locations[0]->id,
        'weekday' => 2, 'start_time' => '09:00:00', 'end_time' => '12:00:00',
    ]);

    app(UpdateBookingSettingsAction::class)->execute(bookingSettingsData(['enabled' => true]));

    expect(BookingSettings::query()->where('therapist_id', $user->id)->value('enabled'))->toBeTrue();
});

it('saves location settings and audits the change', function (): void {
    [$user, , $locations] = bookingSetupTherapist(2);

    app(SaveLocationSettingsAction::class)->execute([
        ['location_id' => $locations[0]->id, 'offered' => true, 'capacity' => 3],
        ['location_id' => $locations[1]->id, 'offered' => false, 'capacity' => 1],
    ]);

    $rows = BookingLocationSettings::query()->where('therapist_id', $user->id)->get()->keyBy('therapist_location_id');
    expect($rows[$locations[0]->id]->capacity)->toBe(3)
        ->and($rows[$locations[0]->id]->offered)->toBeTrue()
        ->and($rows[$locations[1]->id]->offered)->toBeFalse();

    $log = AuditLog::query()->where('action', 'booking_settings.updated')->latest('id')->firstOrFail();
    expect($log->actor_type)->toBe(AuditActorType::Therapist)
        ->and($log->new_values['section'])->toBe('locations');
});

it('rejects capacity outside 1 to 10', function (mixed $capacity): void {
    [, , $locations] = bookingSetupTherapist();

    $errors = bookingSetupValidationErrors(fn () => app(SaveLocationSettingsAction::class)->execute([
        ['location_id' => $locations[0]->id, 'offered' => true, 'capacity' => $capacity],
    ]));

    expect($errors)->toHaveKey('locations');
})->with([0, 11, -2, 'abc', null, '']);

it('rejects another therapist\'s location and a soft deleted location when saving locations', function (): void {
    [, , $theirs] = bookingSetupTherapist();
    [, $profile] = bookingSetupTherapist();
    $deleted = App\Domains\Therapists\Models\TherapistLocation::factory()->softDeleted()->create([
        'therapist_profile_id' => $profile->id,
    ]);

    foreach ([$theirs[0]->id, $deleted->id, 999999, 'nope'] as $badId) {
        $errors = bookingSetupValidationErrors(fn () => app(SaveLocationSettingsAction::class)->execute([
            ['location_id' => $badId, 'offered' => true, 'capacity' => 1],
        ]));
        expect($errors)->toHaveKey('locations');
    }

    expect(BookingLocationSettings::query()->where('therapist_location_id', $theirs[0]->id)->exists())->toBeFalse()
        ->and(BookingLocationSettings::query()->where('therapist_location_id', $deleted->id)->exists())->toBeFalse();
});

it('keeps stored settings of a soft deleted location untouched', function (): void {
    [$user, , $locations] = bookingSetupTherapist();
    app(SaveLocationSettingsAction::class)->execute([
        ['location_id' => $locations[0]->id, 'offered' => true, 'capacity' => 4],
    ]);
    $locations[0]->delete();

    app(SaveLocationSettingsAction::class)->execute([]);

    $row = BookingLocationSettings::query()->where('therapist_location_id', $locations[0]->id)->firstOrFail();
    expect($row->capacity)->toBe(4)->and($row->offered)->toBeTrue();
});

it('refuses every action for a signed out user and for a patient', function (): void {
    expect(fn () => app(UpdateBookingSettingsAction::class)->execute(bookingSettingsData()))
        ->toThrow(AuthorizationException::class);

    $patient = User::factory()->patient()->create();
    test()->actingAs($patient);

    expect(fn () => app(UpdateBookingSettingsAction::class)->execute(bookingSettingsData()))
        ->toThrow(AuthorizationException::class);
    expect(BookingSettings::query()->count())->toBe(0);
});

it('saves the booking email toggle and audits it as booking_settings.updated', function (): void {
    [$user] = bookingSetupTherapist();

    app(UpdateBookingSettingsAction::class)->execute(bookingSettingsData(['notifyEmail' => false]));

    expect(BookingSettings::query()->where('therapist_id', $user->id)->value('notify_email'))->toBeFalse();

    $log = AuditLog::query()->where('action', 'booking_settings.updated')->latest('id')->firstOrFail();
    expect($log->actor_type)->toBe(AuditActorType::Therapist)
        ->and($log->old_values)->toMatchArray(['notify_email' => true])
        ->and($log->new_values)->toMatchArray(['notify_email' => false]);
});
