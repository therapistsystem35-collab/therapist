<?php

declare(strict_types=1);

use App\Console\Commands\ReconcilePatientLimitNotificationsCommand;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Actions\Admin\AdminCreatePatientAction;
use App\Domains\Patients\Events\PatientTherapistCountIncreased;
use App\Domains\Patients\Exceptions\PatientLimitExceededException;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Event;

it('does not create a patient limit notification while the therapist remains under the cap', function (): void {
    User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create(['max_patients' => 2]);

    app(IPatientService::class)->createForTherapist(
        therapistCreatePatientData((int) $profile->user_id, ['phone' => '+96170111001']),
        (int) $profile->user_id,
    );

    expect(Notification::query()
        ->where('to_user_id', $profile->user_id)
        ->where('type', SystemNotificationType::PATIENT_LIMIT_REACHED->value)
        ->count())->toBe(0);
});

it('creates one patient limit notification on the last allowed create and does not repeat when the next create is blocked', function (): void {
    User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create(['max_patients' => 1]);
    $service = app(IPatientService::class);

    $service->createForTherapist(
        therapistCreatePatientData((int) $profile->user_id, ['phone' => '+96170111002']),
        (int) $profile->user_id,
    );

    $notification = Notification::query()
        ->where('to_user_id', $profile->user_id)
        ->where('type', SystemNotificationType::PATIENT_LIMIT_REACHED->value)
        ->sole();

    expect($notification->title)->toBe('Patient Limit Reached')
        ->and($notification->metadata)->toMatchArray([
            'current_count' => 1,
            'max_patients' => 1,
        ]);

    expect(fn () => $service->createForTherapist(
        therapistCreatePatientData((int) $profile->user_id, ['phone' => '+96170111003']),
        (int) $profile->user_id,
    ))->toThrow(PatientLimitExceededException::class);

    expect(Notification::query()
        ->where('to_user_id', $profile->user_id)
        ->where('type', SystemNotificationType::PATIENT_LIMIT_REACHED->value)
        ->count())->toBe(1);
});

it('creates the therapist notification when an admin consumes the last patient slot', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    $profile = TherapistProfile::factory()->create(['max_patients' => 1]);

    app(AdminCreatePatientAction::class)->execute(
        adminCreatePatientData((int) $profile->id, ['phone' => '+96170111004']),
    );

    expect(Notification::query()
        ->where('to_user_id', $profile->user_id)
        ->where('type', SystemNotificationType::PATIENT_LIMIT_REACHED->value)
        ->count())->toBe(1)
        ->and(Notification::query()
            ->where('to_user_id', $admin->id)
            ->where('type', SystemNotificationType::PATIENT_LIMIT_REACHED->value)
            ->count())->toBe(0);
});

it('does not notify when an already active relationship is selected again', function (): void {
    User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create(['max_patients' => 1]);
    $alreadyLinked = Patient::factory()->create([
        'therapist_id' => $profile->user_id,
    ]);

    app(IPatientService::class)->createForTherapist(
        therapistCreatePatientData((int) $profile->user_id, ['phone' => '+96170111005']),
        (int) $profile->user_id,
        (int) $alreadyLinked->user_id,
    );

    expect(Patient::query()->where('therapist_id', $profile->user_id)->count())->toBe(1)
        ->and(Notification::query()
            ->where('to_user_id', $profile->user_id)
            ->where('type', SystemNotificationType::PATIENT_LIMIT_REACHED->value)
            ->count())->toBe(0);
});

it('notifies when a restore reaches the cap and does not repeat for another restore while already over', function (): void {
    User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create(['max_patients' => 2]);

    Patient::factory()->create(['therapist_id' => $profile->user_id]);
    $unlinked = Patient::factory()->create(['therapist_id' => $profile->user_id]);
    $unlinked->delete();
    $secondUnlinked = Patient::factory()->create(['therapist_id' => $profile->user_id]);
    $secondUnlinked->delete();

    app(IPatientService::class)->createForTherapist(
        therapistCreatePatientData((int) $profile->user_id, ['phone' => '+96170111006']),
        (int) $profile->user_id,
        (int) $unlinked->user_id,
    );

    app(IPatientService::class)->createForTherapist(
        therapistCreatePatientData((int) $profile->user_id, ['phone' => '+96170111007']),
        (int) $profile->user_id,
        (int) $secondUnlinked->user_id,
    );

    expect($unlinked->fresh()->trashed())->toBeFalse()
        ->and($secondUnlinked->fresh()->trashed())->toBeFalse()
        ->and(Patient::query()->where('therapist_id', $profile->user_id)->count())->toBe(3)
        ->and(Notification::query()
            ->where('to_user_id', $profile->user_id)
            ->where('type', SystemNotificationType::PATIENT_LIMIT_REACHED->value)
            ->count())->toBe(1);
});

it('reconciles an existing full caseload once and counts inactive relationships', function (): void {
    User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create(['max_patients' => 2]);

    $inactivePatient = Patient::factory()->inactive()->create([
        'therapist_id' => $profile->user_id,
    ]);
    $inactivePatient->user->update(['is_active' => false]);

    Patient::factory()->create([
        'therapist_id' => $profile->user_id,
    ]);

    $this->artisan(ReconcilePatientLimitNotificationsCommand::class)
        ->expectsOutput('Sent 1 patient limit notification(s).')
        ->assertSuccessful();

    $this->artisan(ReconcilePatientLimitNotificationsCommand::class)
        ->expectsOutput('Sent 0 patient limit notification(s).')
        ->assertSuccessful();

    expect(Notification::query()
        ->where('to_user_id', $profile->user_id)
        ->where('type', SystemNotificationType::PATIENT_LIMIT_REACHED->value)
        ->count())->toBe(1);
});

it('dispatches PatientTherapistCountIncreased after a physio create that increases count', function (): void {
    Event::fake([PatientTherapistCountIncreased::class]);

    User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create(['max_patients' => 5]);

    app(IPatientService::class)->createForTherapist(
        therapistCreatePatientData((int) $profile->user_id, ['phone' => '+96170111008']),
        (int) $profile->user_id,
    );

    Event::assertDispatched(PatientTherapistCountIncreased::class, function (PatientTherapistCountIncreased $event) use ($profile): bool {
        return $event->therapistUserId === (int) $profile->user_id
            && $event->previousCount === 0
            && $event->currentCount === 1;
    });
});

it('dispatches PatientTherapistCountIncreased after an admin create that increases count', function (): void {
    Event::fake([PatientTherapistCountIncreased::class]);

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    $profile = TherapistProfile::factory()->create(['max_patients' => 5]);

    app(AdminCreatePatientAction::class)->execute(
        adminCreatePatientData((int) $profile->id, ['phone' => '+96170111009']),
    );

    Event::assertDispatched(PatientTherapistCountIncreased::class, function (PatientTherapistCountIncreased $event) use ($profile): bool {
        return $event->therapistUserId === (int) $profile->user_id
            && $event->previousCount === 0
            && $event->currentCount === 1;
    });
});
