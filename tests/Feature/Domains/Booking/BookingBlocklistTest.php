<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Actions\BlockBookingPhoneAction;
use App\Domains\Booking\Actions\UnblockBookingPhoneAction;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Models\BookingBlockedPhone;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingStrike;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Users\Models\User;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

/*
|--------------------------------------------------------------------------
| Spec v1.8: the therapist blocklist
|--------------------------------------------------------------------------
|
| Keyed on the phone hash per therapist. "Block this number" on a pending row, a list with Unblock on the
| Booking tab, the same generic answer as the strike block, audited, and never a manual booking.
|
*/

function blockedRow(User $therapist, string $phone): BookingBlockedPhone
{
    return BookingBlockedPhone::query()->create([
        'therapist_id' => $therapist->id,
        'phone_hash' => app(BookingPhoneService::class)->parse($phone)->hash,
        'phone_hint' => substr(preg_replace('/\D/', '', $phone), -3),
        'created_at' => now(),
    ]);
}

it('blocks the phone of a pending request from the sheet, audited, and answers the generic blocked message', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $request = acceptPending($therapist, $location, '71 123 456');

    expect(app(BlockBookingPhoneAction::class)->execute($request->id))->toBeTrue();

    $row = BookingBlockedPhone::query()->sole();
    $audit = AuditLog::query()->where('action', 'booking_blocklist.added')->sole();

    expect($row->therapist_id)->toBe($therapist->id)
        ->and($row->phone_hash)->toBe($request->phone_hash)
        ->and($row->phone_hint)->toBe('456')
        ->and($audit->entity_type)->toBe('booking_request')
        ->and($audit->entity_id)->toBe($request->id)
        ->and(json_encode($audit->new_values))->not->toContain('71123456')->not->toContain((string) $request->phone_hash);

    createRequestPhone($therapist, '71 123 456');
    expect(createRequestSubmit($therapist, $location, ['date' => '2026-11-05'])->status)->toBe(R::BLOCKED);
});

it('answers a blocked number exactly as a number at the strike limit', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    blockedRow($therapist, '71 111 111');
    createRequestPhone($therapist, '71 111 111');
    $blocked = createRequestSubmit($therapist, $location, ['date' => '2026-11-05']);

    $struck = app(BookingPhoneService::class)->parse('71 222 222');
    for ($i = 0; $i < 2; $i++) {
        $appointment = AppointmentSchedule::factory()->create(['therapist_id' => $therapist->id, 'guest_patient_name' => 'Walk In', 'patient_id' => null, 'injury_id' => null]);
        BookingStrike::query()->create(['therapist_id' => $therapist->id, 'phone_hash' => $struck->hash, 'appointment_schedule_id' => $appointment->id, 'created_at' => now()]);
    }
    createRequestPhone($therapist, '71 222 222');
    $strike = createRequestSubmit($therapist, $location, ['date' => '2026-11-05']);

    expect($blocked->status)->toBe(R::BLOCKED)->and($strike->status)->toBe($blocked->status)->and(BookingRequest::query()->count())->toBe(0);
});

it('stops a returning patient too, after the file matched, and creates no appointment', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $patient = createRequestPatient($therapist, '71 123 456');
    blockedRow($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456', otpVerified: true);

    $result = createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'fileNumber' => $patient->file_no, 'fullName' => null]);

    expect($result->status)->toBe(R::BLOCKED)->and(AppointmentSchedule::query()->count())->toBe(0);
});

it('blocks one therapist only: the same phone books freely with another therapist', function (): void {
    [$therapist] = acceptSetUp(capacities: [3]);
    blockedRow($therapist, '71 123 456');

    [$other, [$otherLocation]] = acceptSetUp(capacities: [3]);
    createRequestPhone($other, '71 123 456');

    expect(createRequestSubmit($other, $otherLocation)->status)->toBe(R::PENDING);
});

it('never reaches a manual booking: the appointment code does not read the blocklist', function (): void {
    foreach (['app/Domains/Appointments', 'app/Http/Controllers/Api/Physio/PhysioCalendarController.php'] as $path) {
        $files = is_dir(base_path($path)) ? array_map(fn ($f) => $f->getPathname(), iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($path))))) : [base_path($path)];

        foreach ($files as $file) {
            if (is_file($file) && str_ends_with($file, '.php')) {
                expect((string) file_get_contents($file))->not->toContain('BlockedPhone')->not->toContain('BookingPhoneStanding');
            }
        }
    }

    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $patient = createRequestPatient($therapist, '71 123 456');
    blockedRow($therapist, '71 123 456');
    $appointment = AppointmentSchedule::factory()->create([
        'therapist_id' => $therapist->id, 'patient_id' => $patient->id, 'therapist_location_id' => $location->id, 'date' => '2026-11-04', 'time' => '10:00:00',
    ]);

    expect(AppointmentSchedule::query()->findOrFail($appointment->id)->patient_id)->toBe($patient->id);
});

it('is idempotent and never blocks on another therapist request', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $request = acceptPending($therapist, $location, '71 123 456');

    expect(app(BlockBookingPhoneAction::class)->execute($request->id))->toBeTrue()
        ->and(app(BlockBookingPhoneAction::class)->execute($request->id))->toBeFalse()
        ->and(BookingBlockedPhone::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'booking_blocklist.added')->count())->toBe(1);

    [$other] = acceptSetUp();

    expect(app(BlockBookingPhoneAction::class)->execute($request->id))->toBeFalse()
        ->and(BookingBlockedPhone::query()->where('therapist_id', $other->id)->count())->toBe(0);
});

it('unblocks from the list, audited, and only the therapist own row', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $row = blockedRow($therapist, '71 123 456');

    [$other] = acceptSetUp();
    expect(app(UnblockBookingPhoneAction::class)->execute($row->id))->toBeFalse()
        ->and(BookingBlockedPhone::query()->count())->toBe(1);

    $this->actingAs($therapist);
    expect(app(UnblockBookingPhoneAction::class)->execute($row->id))->toBeTrue()
        ->and(BookingBlockedPhone::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'booking_blocklist.removed')->count())->toBe(1);

    createRequestPhone($therapist, '71 123 456');
    expect(createRequestSubmit($therapist, $location, ['date' => '2026-11-05'])->status)->toBe(R::PENDING);
});

it('serves block, the list and unblock through the API', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $request = acceptPending($therapist, $location, '71 123 456');
    $id = rawurlencode(EncryptedId::encode((int) $request->id));

    $this->actingAs($therapist)->postJson("/api/physio/booking-requests/{$id}/block-number")->assertOk()->assertJsonPath('data.blocked', true);
    expect($this->getJson('/api/physio/booking-requests')->json('data.rows.0.blocked'))->toBeTrue();

    $list = $this->getJson('/api/physio/settings/booking')->assertOk()->json('data.blocked_numbers');
    expect($list)->toHaveCount(1)->and($list[0]['hint'])->toBe('456')->and(json_encode($list))->not->toContain('71123456');

    $this->deleteJson('/api/physio/settings/booking/blocked-numbers/'.rawurlencode($list[0]['id']))->assertOk()->assertJsonPath('data.blocked_numbers', []);
});

it('refuses a patient and another therapist on the blocklist routes', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $request = acceptPending($therapist, $location, '71 123 456');
    $id = rawurlencode(EncryptedId::encode((int) $request->id));
    $patient = createRequestPatient($therapist, '71 999 888');

    $this->actingAs(User::query()->findOrFail($patient->user_id))->postJson("/api/physio/booking-requests/{$id}/block-number")->assertForbidden();

    [$other] = acceptSetUp();
    $this->actingAs($other)->postJson("/api/physio/booking-requests/{$id}/block-number")->assertOk()->assertJsonPath('data.blocked', false);
    expect(BookingBlockedPhone::query()->count())->toBe(0);
});
