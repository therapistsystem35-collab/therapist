<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Users\Models\User;
use Illuminate\Support\Str;

// These are booking flow tests: the therapist's plan includes online booking.
beforeEach(fn () => allowOnlineBookingOnEveryPlan());

require_once __DIR__.'/../Domains/Booking/Support/CreateRequestTestHelpers.php';

describe('patient booking API', function (): void {
    it('returns 401 for guests and 403 for a therapist', function (): void {
        $this->getJson('/api/patient/booking/options')->assertUnauthorized();

        $this->actingAs(User::factory()->therapist()->create())
            ->getJson('/api/patient/booking/options')
            ->assertForbidden();
    });

    it('is a 404 while booking is switched off', function (): void {
        config()->set('booking.enabled', false);

        $this->actingAs(User::factory()->patient()->create(['is_active' => true]))
            ->getJson('/api/patient/booking/options')
            ->assertNotFound();
    });

    it('says when no clinic is taking bookings', function (): void {
        config()->set('booking.enabled', true);

        $this->actingAs(User::factory()->patient()->create(['is_active' => true]))
            ->getJson('/api/patient/booking/options')
            ->assertOk()
            ->assertJsonPath('data.therapists', [])
            ->assertJsonPath('data.copy.noneTitle', 'No clinic is taking online bookings for you right now.');
    });

    it('keeps the 422 field names and offers no days at a location the viewer cannot book', function (): void {
        [$therapist, $locations] = createRequestSetUp();
        $patient = createRequestPatient($therapist, '71 123 457');
        $viewer = User::query()->findOrFail($patient->user_id);
        $stranger = User::factory()->patient()->create(['is_active' => true]);

        $this->actingAs($viewer)
            ->getJson('/api/patient/booking/slots?date=11-04-2026')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['therapistId', 'locationId', 'date']);

        $this->actingAs($viewer)
            ->postJson('/api/patient/booking', ['time' => '10am'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['therapistId', 'locationId', 'date', 'time', 'consent', 'idempotencyKey']);

        $this->actingAs($stranger)
            ->getJson('/api/patient/booking/days?'.http_build_query([
                'therapistId' => EncryptedId::encode((int) $therapist->id),
                'locationId' => EncryptedId::encode((int) $locations[0]->id),
            ]))
            ->assertOk()
            ->assertJsonPath('data.days', []);
    });

    it('lists days and slots, confirms a booking, and cancels the appointment', function (): void {
        [$therapist, $locations] = createRequestSetUp();
        $patient = createRequestPatient($therapist, '71 123 456');
        $viewer = User::query()->findOrFail($patient->user_id);

        $options = $this->actingAs($viewer)->getJson('/api/patient/booking/options')->assertOk();
        $options->assertJsonPath('data.copy.heading', 'Book an appointment')
            ->assertJsonPath('data.therapists.0.name', $therapist->fullName())
            ->assertJsonStructure(['data' => [
                'therapists' => [['id', 'name', 'patients' => [['id', 'name', 'fileNo', 'label']], 'locations' => [['id', 'name']]]],
                'copy' => ['title', 'home', 'back', 'heading', 'day', 'noDays', 'lengthZone', 'consent', 'confirm', 'bookingsTitle', 'cancelRequest', 'cancelAppointment'],
            ]]);

        expect(EncryptedId::decode($options->json('data.therapists.0.id')))->toBe((int) $therapist->id)
            ->and(EncryptedId::decode($options->json('data.therapists.0.locations.0.id')))->toBe((int) $locations[0]->id)
            ->and($options->json('data.therapists.0'))->not->toHaveKey('therapistId');

        $fresh = $this->getJson('/api/patient/booking/options')->assertOk();
        foreach (['key', 'patients.0.key', 'patients.0.personKey', 'locations.0.key'] as $field) {
            expect($fresh->json('data.therapists.0.'.$field))->toBeString()->toBe($options->json('data.therapists.0.'.$field));
        }
        expect($fresh->json('data.therapists.0.id'))->not->toBe($options->json('data.therapists.0.id'));

        $therapistId = $options->json('data.therapists.0.id');
        $locationId = $options->json('data.therapists.0.locations.0.id');
        $patientId = $options->json('data.therapists.0.patients.0.id');

        $days = $this->getJson('/api/patient/booking/days?'.http_build_query([
            'therapistId' => $therapistId,
            'locationId' => $locationId,
        ]))->assertOk()->assertJsonStructure(['data' => ['days' => [['date', 'label']]]]);

        expect(collect($days->json('data.days'))->pluck('date'))->toContain('2026-11-04');

        $slots = $this->getJson('/api/patient/booking/slots?'.http_build_query([
            'therapistId' => $therapistId,
            'locationId' => $locationId,
            'date' => '2026-11-04',
        ]))->assertOk()->assertJsonStructure(['data' => ['zone', 'duration', 'slots' => [['start', 'label']]]]);

        expect(collect($slots->json('data.slots'))->pluck('start'))->toContain('10:00');

        $this->postJson('/api/patient/booking', [
            'therapistId' => $therapistId,
            'locationId' => $locationId,
            'patientId' => $patientId,
            'date' => '2026-11-04',
            'time' => '10:00',
            'consent' => false,
            'idempotencyKey' => (string) Str::uuid(),
        ])->assertOk()
            ->assertJsonPath('data.status', 'error')
            ->assertJsonPath('data.message', 'Please agree to the cancellation policy to continue.');

        $this->postJson('/api/patient/booking', [
            'therapistId' => $therapistId,
            'locationId' => $locationId,
            'patientId' => $patientId,
            'date' => '2026-11-04',
            'time' => '10:00',
            'consent' => true,
            'idempotencyKey' => (string) Str::uuid(),
        ])->assertOk()
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.message', 'Your appointment is confirmed. You can manage it in Visits.')
            ->assertJsonPath('data.clearConsent', true)
            ->assertJsonStructure(['data' => ['status', 'message', 'clearTime', 'clearConsent']]);

        $mine = $this->getJson('/api/patient/booking/mine')->assertOk()
            ->assertJsonPath('data.rows.0.zoneLabel', 'Beirut time')
            ->assertJsonPath('data.rows.0.personKey', $options->json('data.therapists.0.patients.0.personKey'))
            ->assertJsonPath('data.rows.0.patientName', $options->json('data.therapists.0.patients.0.name'))
            ->assertJsonPath('data.rows.0.statusText', 'Confirmed')
            ->assertJsonPath('data.rows.0.canCancelAppointment', true)
            ->assertJsonStructure(['data' => ['rows' => [[
                'requestId', 'when', 'forName', 'meta', 'state', 'statusText', 'insideCutoff', 'canCancelRequest', 'canCancelAppointment',
            ]]]]);

        $this->postJson('/api/patient/booking/requests/'.rawurlencode((string) $mine->json('data.rows.0.requestId')).'/cancel-appointment')
            ->assertOk()
            ->assertJsonPath('data.title', 'Cancelled')
            ->assertJsonPath('data.status', 'success');

        $this->postJson('/api/patient/booking/requests/'.rawurlencode(EncryptedId::encode(999999)).'/cancel')
            ->assertOk()
            ->assertJsonPath('data.status', 'warning');
    });

    it('cancels a pending booking request for the owning patient', function (): void {
        require_once __DIR__.'/../Domains/Booking/Support/AcceptTestHelpers.php';

        [$therapist, $locations] = createRequestSetUp();
        $patient = createRequestPatient($therapist, '71 555 001');
        $viewer = User::query()->findOrFail($patient->user_id);
        $pending = acceptPending($therapist, $locations[0], '71 555 001', 'Ahmad Nasser', [
            'date' => '2026-11-05',
            'startTime' => '11:00',
        ]);

        $mine = $this->actingAs($viewer)
            ->getJson('/api/patient/booking/mine')
            ->assertOk()
            ->assertJsonPath('data.rows.0.canCancelRequest', true);

        expect(EncryptedId::decode($mine->json('data.rows.0.requestId')))->toBe((int) $pending->id);

        $this->actingAs($viewer)
            ->postJson('/api/patient/booking/requests/'.rawurlencode((string) $mine->json('data.rows.0.requestId')).'/cancel')
            ->assertOk()
            ->assertJsonPath('data.title', 'Cancelled')
            ->assertJsonPath('data.status', 'success');
    });
});
