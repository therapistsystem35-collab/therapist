<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Users\Models\User;
use Illuminate\Support\Str;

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

    it('lists days and slots, confirms a booking, and cancels the appointment', function (): void {
        [$therapist, $locations] = createRequestSetUp();
        $patient = createRequestPatient($therapist, '71 123 456');
        $viewer = User::query()->findOrFail($patient->user_id);

        $options = $this->actingAs($viewer)->getJson('/api/patient/booking/options')->assertOk();
        $options->assertJsonPath('data.copy.heading', 'Book an appointment')
            ->assertJsonPath('data.therapists.0.name', $therapist->fullName());

        expect(EncryptedId::decode($options->json('data.therapists.0.id')))->toBe((int) $therapist->id)
            ->and(EncryptedId::decode($options->json('data.therapists.0.locations.0.id')))->toBe((int) $locations[0]->id)
            ->and($options->json('data.therapists.0'))->not->toHaveKey('therapistId');

        $therapistId = $options->json('data.therapists.0.id');
        $locationId = $options->json('data.therapists.0.locations.0.id');
        $patientId = $options->json('data.therapists.0.patients.0.id');

        $days = $this->getJson('/api/patient/booking/days?'.http_build_query([
            'therapistId' => $therapistId,
            'locationId' => $locationId,
        ]))->assertOk();

        expect(collect($days->json('data.days'))->pluck('date'))->toContain('2026-11-04');

        $slots = $this->getJson('/api/patient/booking/slots?'.http_build_query([
            'therapistId' => $therapistId,
            'locationId' => $locationId,
            'date' => '2026-11-04',
        ]))->assertOk();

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
            ->assertJsonPath('data.message', 'Your appointment is confirmed. It is in the list below.')
            ->assertJsonPath('data.clearConsent', true);

        $mine = $this->getJson('/api/patient/booking/mine')->assertOk()
            ->assertJsonPath('data.rows.0.statusText', 'Confirmed')
            ->assertJsonPath('data.rows.0.canCancelAppointment', true);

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
