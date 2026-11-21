<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\ReminderMessageStatus;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['app.timezone' => 'Asia/Beirut']);
    Carbon::setTestNow(Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function remindersApiTherapist(bool $withReminders = true): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id, 'timezone' => 'Asia/Beirut']);

    if ($withReminders) {
        assignTherapistBasicAutomationPlan($user);
    }

    return $user;
}

/**
 * A delivered reminder for an appointment two days ago (the Past tab).
 *
 * @param  array<string, mixed>  $overrides
 */
function remindersApiRow(User $therapist, array $overrides = []): AppointmentReminderMessage
{
    $at = now()->subHour();

    return AppointmentReminderMessage::query()->create(array_merge([
        'correlation_id' => (string) Str::uuid(),
        'source' => AppointmentReminderMessage::SOURCE_LIVE,
        'therapist_id' => $therapist->id,
        'patient_name' => 'Rana Saleh',
        'appointment_date' => '2026-07-20',
        'appointment_time' => '14:30:00',
        'appointment_timezone' => 'Asia/Beirut',
        'template' => 'appointment_reminder',
        'status' => ReminderMessageStatus::Delivered,
        'occurred_at' => $at,
        'queued_at' => $at,
        'accepted_at' => $at,
        'sent_at' => $at,
        'delivered_at' => $at,
    ], $overrides));
}

it('rejects a guest and a patient', function (): void {
    $this->getJson('/api/physio/reminders')->assertUnauthorized();

    $patient = User::factory()->patient()->create();
    $this->actingAs($patient)->getJson('/api/physio/reminders')->assertForbidden();
});

it('answers the lock and no rows when the plan has no reminders', function (): void {
    $therapist = remindersApiTherapist(withReminders: false);
    remindersApiRow($therapist);

    $this->actingAs($therapist)->getJson('/api/physio/reminders')
        ->assertOk()
        ->assertJsonPath('data.locked', true)
        ->assertJsonStructure(['data' => ['locked', 'upgrade_plan']])
        ->assertJsonMissingPath('data.rows');
});

it('lists only the therapist\'s own past reminders with the status filters', function (): void {
    $owner = remindersApiTherapist();
    $other = remindersApiTherapist();
    remindersApiRow($owner, ['patient_name' => 'Own Patient']);
    remindersApiRow($other, ['patient_name' => 'Someone Else']);

    $response = $this->actingAs($owner)->getJson('/api/physio/reminders?tab=past&range=all')
        ->assertOk()
        ->assertJsonPath('data.locked', false)
        ->assertJsonPath('data.tab', 'past')
        ->assertJsonPath('data.meta.total', 1)
        ->assertJsonPath('data.rows.0.patient_name', 'Own Patient')
        ->assertJsonPath('data.rows.0.label', 'delivered')
        ->assertJsonStructure(['data' => [
            'paused', 'status', 'range', 'range_limited', 'empty_state',
            'rows' => [['key', 'patient_name', 'patient_id', 'appointment', 'appointment_time', 'location', 'label', 'hint', 'steps' => [['key', 'label', 'reached', 'time', 'problem', 'waiting']], 'progress', 'latest_event']],
            'meta' => ['current_page', 'last_page', 'per_page', 'total', 'from', 'to'],
            'filters' => [['value', 'count', 'active', 'tone']],
            'ranges' => [['value', 'active']],
        ]]);

    expect(json_encode($response->json()))->not->toContain('Someone Else');
});

it('searches and filters by status', function (): void {
    $therapist = remindersApiTherapist();
    remindersApiRow($therapist, ['patient_name' => 'Rana Saleh']);
    remindersApiRow($therapist, ['patient_name' => 'Karim Haddad', 'status' => ReminderMessageStatus::Read, 'read_at' => now()->subMinutes(30)]);

    $this->actingAs($therapist)->getJson('/api/physio/reminders?tab=past&range=all&q=Karim')
        ->assertOk()
        ->assertJsonPath('data.meta.total', 1)
        ->assertJsonPath('data.rows.0.patient_name', 'Karim Haddad');

    $this->actingAs($therapist)->getJson('/api/physio/reminders?tab=past&range=all&status=read')
        ->assertOk()
        ->assertJsonPath('data.status', 'read')
        ->assertJsonPath('data.meta.total', 1)
        ->assertJsonPath('data.rows.0.label', 'read');
});

it('refuses an unknown tab, status or range with stable field names', function (): void {
    $therapist = remindersApiTherapist();

    $this->actingAs($therapist)->getJson('/api/physio/reminders?tab=later&status=lost&range=9')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['tab', 'status', 'range']);
});
