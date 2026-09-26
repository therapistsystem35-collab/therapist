<?php

declare(strict_types=1);

use App\Domains\Therapists\Actions\UpdateTherapistReminderSettingsAction;
use App\Domains\Therapists\DTO\UpdateTherapistReminderSettingsData;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Events\TherapistReminderTimingChanged;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

it('atomically updates reminder display name and timing', function (): void {
    Event::fake([TherapistReminderTimingChanged::class]);

    $user = User::factory()->therapist()->create([
        'first_name' => 'Fadi',
        'last_name' => 'Khoury',
    ]);
    $profile = TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'reminder_display_name' => null,
        'reminder_mode' => ReminderMode::Relative->value,
        'reminder_time' => null,
    ]);

    $action = app(UpdateTherapistReminderSettingsAction::class);

    $updated = $action->execute(new UpdateTherapistReminderSettingsData(
        therapistUserId: (int) $user->id,
        reminderDisplayName: 'Dr. Fadi Clinic',
        reminderMode: ReminderMode::FixedTime,
        reminderTime: '10:30',
    ));

    expect($updated->reminder_display_name)->toBe('Dr. Fadi Clinic')
        ->and($updated->reminder_mode)->toBe(ReminderMode::FixedTime)
        ->and($updated->reminder_time)->toBe('10:30:00');

    $fresh = $profile->fresh();
    expect($fresh->reminder_display_name)->toBe('Dr. Fadi Clinic')
        ->and($fresh->reminder_mode)->toBe(ReminderMode::FixedTime)
        ->and($fresh->reminder_time)->toBe('10:30:00');

    Event::assertDispatched(TherapistReminderTimingChanged::class);
});

it('rolls back both name and timing if timing validation fails', function (): void {
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'reminder_display_name' => 'Original Name',
        'reminder_mode' => ReminderMode::Relative->value,
        'reminder_time' => null,
    ]);

    $action = app(UpdateTherapistReminderSettingsAction::class);

    try {
        $action->execute(new UpdateTherapistReminderSettingsData(
            therapistUserId: (int) $user->id,
            reminderDisplayName: 'Should Not Persist',
            reminderMode: ReminderMode::FixedTime,
            reminderTime: null, // Fixed daily requires a time!
        ));
        test()->fail('Expected ValidationException was not thrown.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('formReminderTime');
    }

    $fresh = $profile->fresh();
    expect($fresh->reminder_display_name)->toBe('Original Name')
        ->and($fresh->reminder_mode)->toBe(ReminderMode::Relative)
        ->and($fresh->reminder_time)->toBeNull();
});

it('saves only the display name, with no re-arm, when the save carries no timing', function (): void {
    Event::fake([TherapistReminderTimingChanged::class]);
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'reminder_mode' => ReminderMode::FixedTime->value,
        'reminder_time' => '09:00:00',
    ]);

    app(UpdateTherapistReminderSettingsAction::class)->execute(new UpdateTherapistReminderSettingsData(
        therapistUserId: (int) $user->id,
        reminderDisplayName: 'Dr. Maya',
    ));

    $fresh = $profile->fresh();

    expect($fresh->reminder_display_name)->toBe('Dr. Maya')
        ->and($fresh->reminder_mode)->toBe(ReminderMode::FixedTime)
        ->and($fresh->reminder_time)->toBe('09:00:00');
    Event::assertNotDispatched(TherapistReminderTimingChanged::class);
});
