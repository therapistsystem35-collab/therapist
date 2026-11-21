<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Gate;

function reminderPolicyPhysio(bool $basic): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $basic ? assignTherapistBasicAutomationPlan($user) : assignTherapistStarterPlan($user);

    return $user->fresh();
}

function reminderPolicyMessage(?int $therapistId): AppointmentReminderMessage
{
    return new AppointmentReminderMessage(['therapist_id' => $therapistId]);
}

it('lets a Basic physio open their own reminder log', function (): void {
    $owner = reminderPolicyPhysio(true);

    expect(Gate::forUser($owner)->allows('viewOwnLog', AppointmentReminderMessage::class))->toBeTrue();
});

it('refuses a Starter physio their own reminder log', function (): void {
    $starter = reminderPolicyPhysio(false);

    expect(Gate::forUser($starter)->allows('viewOwnLog', AppointmentReminderMessage::class))->toBeFalse();
});

it('keeps the own-log abilities away from admins and patients, and the full log admin only', function (): void {
    $admin = User::factory()->admin()->create();
    $patient = User::factory()->patient()->create();
    $physio = reminderPolicyPhysio(true);
    $message = reminderPolicyMessage((int) $physio->id);

    expect(Gate::forUser($admin)->allows('viewOwnLog', AppointmentReminderMessage::class))->toBeFalse()
        ->and(Gate::forUser($patient)->allows('viewOwnLog', AppointmentReminderMessage::class))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('viewAny', AppointmentReminderMessage::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('view', $message))->toBeTrue()
        ->and(Gate::forUser($physio)->allows('viewAny', AppointmentReminderMessage::class))->toBeFalse()
        ->and(Gate::forUser($physio)->allows('view', $message))->toBeFalse()
        ->and(Gate::forUser($patient)->allows('viewAny', AppointmentReminderMessage::class))->toBeFalse();
});
