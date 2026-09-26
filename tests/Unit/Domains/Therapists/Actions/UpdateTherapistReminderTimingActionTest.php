<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Therapists\Actions\UpdateTherapistReminderTimingAction;
use App\Domains\Therapists\DTO\UpdateTherapistReminderTimingData;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Events\TherapistReminderTimingChanged;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Event;

it('dispatches TherapistReminderTimingChanged after a real timing change', function (): void {
    Event::fake([TherapistReminderTimingChanged::class]);

    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'reminder_mode' => ReminderMode::Relative->value,
        'reminder_time' => null,
    ]);

    app(UpdateTherapistReminderTimingAction::class)->execute(new UpdateTherapistReminderTimingData(
        therapistUserId: (int) $user->id,
        reminderMode: ReminderMode::FixedTime,
        reminderTime: '09:00',
    ));

    Event::assertDispatched(TherapistReminderTimingChanged::class, function (TherapistReminderTimingChanged $event) use ($user): bool {
        return $event->therapistUserId === (int) $user->id
            && $event->actorId === (int) $user->id;
    });
});

it('re-triggers the re-arm without writing or auditing when timing is re-saved unchanged', function (): void {
    Event::fake([TherapistReminderTimingChanged::class]);

    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'reminder_mode' => ReminderMode::FixedTime->value,
        'reminder_time' => '09:00:00',
    ]);

    app(UpdateTherapistReminderTimingAction::class)->execute(new UpdateTherapistReminderTimingData(
        therapistUserId: (int) $user->id,
        reminderMode: ReminderMode::FixedTime,
        reminderTime: '09:00',
    ));

    Event::assertDispatched(TherapistReminderTimingChanged::class, 1);
    expect(AuditLog::query()->where('action', 'therapist.reminder_timing_updated')->exists())->toBeFalse();
});

it('keeps the saved timing when the re-arm listener fails', function (): void {
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'reminder_mode' => ReminderMode::Relative->value,
        'reminder_time' => null,
    ]);
    Event::listen(TherapistReminderTimingChanged::class, static function (): void {
        throw new RuntimeException('re-arm failed');
    });

    expect(fn () => app(UpdateTherapistReminderTimingAction::class)->execute(new UpdateTherapistReminderTimingData(
        therapistUserId: (int) $user->id,
        reminderMode: ReminderMode::FixedTime,
        reminderTime: '09:00',
    )))->toThrow(RuntimeException::class, 're-arm failed');

    $fresh = $profile->fresh();

    expect($fresh->reminder_mode)->toBe(ReminderMode::FixedTime)
        ->and($fresh->reminder_time)->toBe('09:00:00');
});
