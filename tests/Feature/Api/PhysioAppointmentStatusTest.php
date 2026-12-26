<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Events\TherapistCalendarUpdated;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Event;

function statusFixture(array $attributes = []): array
{
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);
    $appointment = AppointmentSchedule::factory()->create([
        'therapist_id' => $owner->id,
        'patient_id' => $patient->id,
        'guest_patient_name' => null,
        'injury_id' => null,
        'date' => now()->addDays(2)->toDateString(),
        'status' => AppointmentStatus::Scheduled->value,
        ...$attributes,
    ]);

    return [$owner, $appointment, '/api/physio/calendar/appointments/'.rawurlencode(EncryptedId::encode((int) $appointment->id)).'/status'];
}

it('rejects a guest and hides another therapist\'s appointment', function (): void {
    [, $appointment, $url] = statusFixture();

    $this->postJson($url, ['status' => 'completed'])->assertUnauthorized();

    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $other->id]);
    $this->actingAs($other)->postJson($url, ['status' => 'completed'])->assertNotFound();

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Scheduled);
});

it('validates the status', function (): void {
    [$owner, , $url] = statusFixture();

    $this->actingAs($owner)->postJson($url, ['status' => 'closed'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status']);
});

it('moves an appointment through the statuses the detail modal offers', function (string $status, AppointmentStatus $expected): void {
    [$owner, $appointment, $url] = statusFixture(['date' => now()->subDay()->toDateString()]);

    $this->actingAs($owner)->postJson($url, ['status' => $status])->assertOk()->assertJsonPath('data.saved', true);

    expect($appointment->fresh()->status)->toBe($expected);
})->with([
    'complete' => ['completed', AppointmentStatus::Completed],
    'missed' => ['missed', AppointmentStatus::Missed],
    'cancel' => ['cancelled', AppointmentStatus::Cancelled],
]);

it('broadcasts calendar.updated when status changes', function (): void {
    Event::fake([TherapistCalendarUpdated::class]);
    [$owner, , $url] = statusFixture();

    $this->actingAs($owner)->postJson($url, ['status' => 'cancelled'])->assertOk();

    Event::assertDispatched(TherapistCalendarUpdated::class, fn (TherapistCalendarUpdated $e): bool => $e->therapistId === (int) $owner->id);
});

it('refuses to mark a future appointment completed or missed with a 422, and still cancels it', function (): void {
    [$owner, $appointment, $url] = statusFixture();

    foreach (['completed', 'missed'] as $status) {
        $this->actingAs($owner)->postJson($url, ['status' => $status])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }
    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Scheduled);

    $this->actingAs($owner)->postJson($url, ['status' => 'cancelled'])->assertOk();
    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Cancelled);
});

it('cancels a past appointment', function (): void {
    [$owner, $appointment, $url] = statusFixture(['date' => now()->subDay()->toDateString(), 'status' => AppointmentStatus::Completed->value]);

    $this->actingAs($owner)->postJson($url, ['status' => 'cancelled'])->assertOk();

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Cancelled);
});

it('sets a future appointment back to scheduled', function (): void {
    [$owner, $appointment, $url] = statusFixture(['status' => AppointmentStatus::Cancelled->value]);

    $this->actingAs($owner)->postJson($url, ['status' => 'scheduled'])->assertOk();

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Scheduled);
});

it('refuses to set a finished appointment back to scheduled with a 422', function (): void {
    [$owner, $appointment, $url] = statusFixture([
        'status' => AppointmentStatus::Completed->value,
        'date' => now()->subDays(3)->toDateString(),
    ]);

    $this->actingAs($owner)->postJson($url, ['status' => 'scheduled'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status']);

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Completed);
});

it('sends the status fields the modal reads with each calendar event', function (): void {
    [$owner, $appointment] = statusFixture();
    $date = $appointment->date->toDateString();

    $this->actingAs($owner)->getJson('/api/physio/calendar?'.http_build_query(['start' => $date.'T00:00:00', 'end' => $date.'T23:59:59']))
        ->assertOk()
        ->assertJsonPath('data.events.0.extendedProps.detail.statusValue', 'scheduled')
        ->assertJsonPath('data.events.0.extendedProps.detail.canRevertToScheduled', true);
});
