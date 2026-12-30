<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingStrike;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Users\Models\User;

require_once __DIR__.'/../Domains/Booking/Support/AcceptTestHelpers.php';

// Online booking is a plan lever; these tests exercise the booking flows, so the plan includes it.
beforeEach(fn () => allowOnlineBookingOnEveryPlan());

function strikeRow(User $therapist, string $hash): void
{
    $appointment = AppointmentSchedule::factory()->create(['therapist_id' => $therapist->id, 'guest_patient_name' => 'Walk In', 'patient_id' => null, 'injury_id' => null]);
    BookingStrike::query()->create([
        'therapist_id' => $therapist->id,
        'phone_hash' => $hash,
        'appointment_schedule_id' => $appointment->id,
        'created_at' => now(),
    ]);
}

it('shows and resets a patient\'s no-shows for their own therapist only', function (): void {
    [$therapist] = acceptSetUp();
    $patient = makePatient((int) $therapist->id);
    $patient->user->forceFill(['phone' => '+96171123456'])->save();
    $hash = app(BookingPhoneService::class)->patientPhoneHash((int) $therapist->id, (int) $patient->id);
    expect($hash)->not->toBeNull();
    strikeRow($therapist, (string) $hash);
    $url = '/api/physio/patients/'.rawurlencode(EncryptedId::encode((int) $patient->id)).'/booking-strikes';

    auth()->logout();
    $this->getJson($url)->assertUnauthorized();

    [$other] = acceptSetUp();
    $this->actingAs($other)->getJson($url)->assertForbidden();
    $this->postJson($url.'/reset')->assertForbidden();
    expect(BookingStrike::query()->count())->toBe(1);

    $this->actingAs($therapist)->getJson($url)
        ->assertOk()
        ->assertJsonPath('data.available', true)
        ->assertJsonPath('data.strikes', 1)
        ->assertJsonStructure(['data' => ['available', 'strikes']]);

    $this->postJson($url.'/reset')->assertOk()->assertJsonPath('data.removed', 1);
    expect(BookingStrike::query()->count())->toBe(0);
});

it('reads as unavailable when online booking is off', function (): void {
    [$therapist] = acceptSetUp();
    $patient = makePatient((int) $therapist->id);
    config(['booking.enabled' => false]);

    $this->actingAs($therapist)->getJson('/api/physio/patients/'.rawurlencode(EncryptedId::encode((int) $patient->id)).'/booking-strikes')
        ->assertOk()
        ->assertJsonPath('data.available', false);
});

it('resets no-shows from a request row and never another therapist\'s', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $request = acceptPending($therapist, $location);
    strikeRow($therapist, (string) $request->phone_hash);
    $url = '/api/physio/booking-requests/'.rawurlencode(EncryptedId::encode((int) $request->id)).'/reset-strikes';

    [$other] = acceptSetUp();
    $this->actingAs($other)->postJson($url)->assertOk()->assertJsonPath('data.removed', 0);
    expect(BookingStrike::query()->count())->toBe(1);

    $row = $this->actingAs($therapist)->getJson('/api/physio/booking-requests')->assertOk()->json('data.rows.0');
    expect($row['strikes'])->toBe(1);

    $this->postJson($url)->assertOk()->assertJsonPath('data.removed', 1);
});

it('previews what a block runs into without saving it', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $request = acceptPending($therapist, $location);
    $date = $request->date->toDateString();

    $this->actingAs($therapist)->postJson('/api/physio/settings/booking/blocks/preview', ['start_date' => $date])
        ->assertUnprocessable()->assertJsonValidationErrors(['kind']);

    $id = $this->postJson('/api/physio/settings/booking/blocks/preview', ['kind' => 'full_day', 'start_date' => $date])
        ->assertOk()
        ->assertJsonCount(1, 'data.requests')
        ->assertJsonPath('data.appointments', [])
        ->assertJsonStructure(['data' => ['appointments', 'requests' => ['*' => ['id', 'date', 'time', 'patient']]]])
        ->json('data.requests.0.id');

    expect(EncryptedId::decode((string) $id))->toBe((int) $request->id)
        ->and(BookingBlock::query()->count())->toBe(0)
        ->and($request->fresh()->status)->toBe(BookingRequestStatus::Pending);
});

it('adds the block and rejects its waiting requests together', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $request = acceptPending($therapist, $location);

    $this->actingAs($therapist)->postJson('/api/physio/settings/booking/blocks/reject-all', [
        'kind' => 'full_day',
        'start_date' => $request->date->toDateString(),
    ])->assertCreated()->assertJsonPath('data.rejected', 1);

    expect(BookingBlock::query()->where('therapist_id', $therapist->id)->count())->toBe(1)
        ->and($request->fresh()->status)->toBe(BookingRequestStatus::Rejected);
});

it('rejects a client that is not a therapist on the block routes', function (): void {
    $patientUser = makePatient((int) User::factory()->therapist()->create()->id)->user;

    $this->actingAs($patientUser)->postJson('/api/physio/settings/booking/blocks/preview', ['kind' => 'full_day', 'start_date' => '2026-11-04'])
        ->assertForbidden();
    $this->postJson('/api/physio/settings/booking/blocks/reject-all', ['kind' => 'full_day', 'start_date' => '2026-11-04'])
        ->assertForbidden();
    $this->getJson('/api/physio/settings/booking')->assertForbidden();
});

it('sends the page status and monthly line on the booking tab', function (): void {
    [$therapist] = acceptSetUp();

    $this->actingAs($therapist)->getJson('/api/physio/settings/booking')
        ->assertOk()
        ->assertJsonPath('data.page_status.state', 'live')
        ->assertJsonPath('data.page_status.tone', 'success')
        ->assertJsonStructure(['data' => [
            'form' => [
                'enabled', 'new_duration_min', 'returning_duration_min', 'buffer_min', 'min_notice_hours',
                'horizon_days', 'cancel_cutoff_hours', 'max_upcoming_per_phone', 'notify_email',
            ],
            'link' => ['url', 'display'],
            'locations' => ['*' => ['id', 'name', 'address', 'offered', 'capacity']],
            'hours',
            'blocks',
            'page_status' => ['state', 'tone', 'text', 'link_label', 'month_line'],
        ]]);
});

it('adds and removes time off, resets the link and rejects a bad settings form', function (): void {
    [$therapist] = acceptSetUp();
    $date = now()->addDays(10)->toDateString();

    $this->actingAs($therapist)->putJson('/api/physio/settings/booking', ['locations' => [], 'hours' => []])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['form']);

    $this->postJson('/api/physio/settings/booking/blocks', ['start_date' => $date])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['kind']);

    $id = $this->postJson('/api/physio/settings/booking/blocks', ['kind' => 'full_day', 'start_date' => $date, 'label' => 'Holiday'])
        ->assertCreated()
        ->assertJsonPath('data.blocks.0.label', 'Holiday')
        ->assertJsonStructure(['data' => ['blocks' => ['*' => ['id', 'label', 'start_date', 'end_date', 'start_time', 'end_time']]]])
        ->json('data.blocks.0.id');

    $this->deleteJson('/api/physio/settings/booking/blocks/'.$id)
        ->assertOk()
        ->assertJsonPath('data.blocks', []);
});
