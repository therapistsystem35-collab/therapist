<?php

declare(strict_types=1);

/*
 * Guardians of a patient file (group F of docs/najdi/audits/booking-final/scenarios.md).
 */

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Services\BookingPortalService;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/Support/CreateRequestTestHelpers.php';

/** A therapist, a dependent child with no guardian yet. */
function guardianSetUp(): array
{
    [$therapist, $locations] = createRequestSetUp(['max_upcoming_per_phone' => 5], [3]);
    Mail::fake();
    $child = Patient::factory()->create([
        'therapist_id' => $therapist->id,
        'user_id' => User::factory()->patient()->create(['first_name' => 'Lina', 'last_name' => 'Nasser', 'phone' => null])->id,
    ]);
    test()->actingAs($therapist);

    return [$therapist, $locations[0], $child];
}

function guardianAdd(Patient $child, array $data = [])
{
    return test()->postJson('/api/physio/patients/'.rawurlencode(EncryptedId::encode((int) $child->id)).'/guardians', array_merge(
        ['first_name' => 'Maya', 'last_name' => 'Nasser', 'phone' => '+96171123456', 'relationship' => 'mother'],
        $data,
    ));
}

function guardianBooks($therapist, $location, Patient $child, string $phone, string $time = '10:00'): string
{
    createRequestPhone($therapist, $phone);
    // Each guardian has their own account and code: the one whose phone is typed.
    $owner = User::query()->where('phone_normalized', app(BookingPhoneService::class)->parse($phone)->comparable)->orderBy('id')->firstOrFail();

    return createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'bookingCode' => bookingCodeFor($owner), 'patientId' => $child->id, 'fullName' => null, 'startTime' => $time])->status;
}

it('F07 a child can have two guardians and each can book', function (): void {
    [$therapist, $location, $child] = guardianSetUp();

    guardianAdd($child)->assertOk();
    guardianAdd($child, ['first_name' => 'Ziad', 'phone' => '+96170111222', 'relationship' => 'father'])->assertOk();

    expect(GuardianPatient::query()->active()->where('patient_id', $child->id)->count())->toBe(2)
        ->and(guardianBooks($therapist, $location, $child, '71 123 456'))->toBe('confirmed')
        ->and(guardianBooks($therapist, $location, $child, '70 111 222', '11:00'))->toBe('confirmed');
});

it('F13 F14 a wrong guardian is removed and the right one added; the removed one loses access', function (): void {
    [$therapist, $location, $child] = guardianSetUp();
    guardianAdd($child)->assertOk();
    $wrong = GuardianPatient::query()->where('patient_id', $child->id)->sole();

    $this->deleteJson('/api/physio/patients/'.rawurlencode(EncryptedId::encode((int) $child->id)).'/guardians/'.rawurlencode(EncryptedId::encode((int) $wrong->id)))->assertOk();
    guardianAdd($child, ['first_name' => 'Rita', 'phone' => '+96170111222'])->assertOk();

    expect(guardianBooks($therapist, $location, $child, '71 123 456'))->toBe('file_not_found')
        ->and(guardianBooks($therapist, $location, $child, '70 111 222'))->toBe('confirmed')
        ->and($wrong->refresh()->revoked_at)->not->toBeNull();
    $this->assertDatabaseHas('audit_logs', ['action' => 'patient.guardian_relationship_removed']);
});

it('F15 a phone that belongs to someone with another name is not linked without a confirmation', function (): void {
    [, , $child] = guardianSetUp();
    User::factory()->patient()->create(['first_name' => 'Karim', 'last_name' => 'Fares', 'phone' => '+96171123456']);

    $response = guardianAdd($child)->assertUnprocessable()->assertJsonValidationErrors('confirmed');

    expect($response->json('errors.confirmed.0'))->not->toContain('Fares')
        ->not->toContain('Stored')->not->toContain('Rami')
        ->and(GuardianPatient::query()->where('patient_id', $child->id)->count())->toBe(0);

    guardianAdd($child, ['confirmed' => true])->assertOk();
    expect(GuardianPatient::query()->active()->where('patient_id', $child->id)->count())->toBe(1);
});

it('F15 a therapist or admin phone is never linked as a guardian', function (): void {
    [, , $child] = guardianSetUp();
    User::factory()->therapist()->create(['phone' => '+96171123456']);

    guardianAdd($child, ['confirmed' => true])->assertUnprocessable()->assertJsonValidationErrors('phone');
});

it('F16 the same guardian phone for a second child reuses the one account', function (): void {
    [$therapist, , $child] = guardianSetUp();
    $second = Patient::factory()->create(['therapist_id' => $therapist->id, 'user_id' => User::factory()->patient()->create(['phone' => null])->id]);

    guardianAdd($child)->assertOk();
    guardianAdd($second)->assertOk();

    expect(User::query()->where('phone', '+96171123456')->count())->toBe(1)
        ->and(GuardianPatient::query()->active()->count())->toBe(2);
});

it('F17 a grown up dependent with their own phone books for themself', function (): void {
    [$therapist, $location, $child] = guardianSetUp();
    guardianAdd($child)->assertOk();
    $child->user->update(['phone' => '+96176555444']);

    expect(guardianBooks($therapist, $location, $child, '76 555 444'))->toBe('confirmed');
});

it('F18 F19 the guardian sees the child appointment; a stranger and a removed guardian do not', function (): void {
    [$therapist, $location, $child] = guardianSetUp();
    guardianAdd($child)->assertOk();
    expect(guardianBooks($therapist, $location, $child, '71 123 456'))->toBe('confirmed');
    $appointment = AppointmentSchedule::query()->where('patient_id', $child->id)->sole();
    $link = GuardianPatient::query()->where('patient_id', $child->id)->sole();
    $guardian = User::query()->findOrFail($link->guardian_user_id);
    $stranger = User::factory()->patient()->create();
    $portal = app(BookingPortalService::class);

    expect($portal->holdsAppointment($guardian, $appointment))->toBeTrue()
        ->and($portal->holdsAppointment($stranger, $appointment))->toBeFalse();

    $link->markRevoked((int) $therapist->id, 'removed_by_therapist');
    expect(app(BookingPortalService::class)->holdsAppointment($guardian, $appointment))->toBeFalse();
});

it('spec 34 the portal does not list a therapist who turned online booking off', function (): void {
    [$therapist] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    $portal = app(BookingPortalService::class);

    expect($portal->bookableTherapists($patient->user))->toHaveCount(1);

    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => false]);

    expect(app(BookingPortalService::class)->bookableTherapists($patient->user))->toBe([]);
});
