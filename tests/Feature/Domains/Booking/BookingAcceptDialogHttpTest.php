<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

/*
 * HUS-169 through the routes the accept dialog uses: what the sheet offers for one phone with two files,
 * and which key each kind of error comes back on (the dialog shows field keys under the field and
 * `request` as an alert, AppointmentsPage.requests.test.tsx).
 */

function dialogAcceptUrl(BookingRequest $request): string
{
    return '/api/physio/booking-requests/'.rawurlencode(EncryptedId::encode((int) $request->id)).'/accept';
}

/** @return array<string, mixed> the sheet row of this request */
function dialogSheetRow($test, BookingRequest $request): array
{
    $rows = $test->getJson('/api/physio/booking-requests')->assertOk()->json('data.rows');

    // EncryptedId is randomized per encode, so ids are compared decoded.
    return collect($rows)->firstOrFail(fn (array $row): bool => EncryptedId::decode((string) $row['id']) === (int) $request->id);
}

/** @return list<int|string> the choice values, with the file of each Book for choice decoded to its id */
function dialogChoiceValues(array $row): array
{
    return array_map(
        static fn (string $value): int|string => str_starts_with($value, 'book_file:') ? EncryptedId::decode(substr($value, 10)) : $value,
        array_column($row['accept']['choices'], 'value'),
    );
}

it('HUS-169 offers one Book for choice per file when one phone has two files here, and books into the file picked', function (): void {
    [$therapist, [$location]] = acceptSetUp(['max_upcoming_per_phone' => 5]);
    $owner = createRequestPatient($therapist, '71 123 456', 'Maya', 'Nasser');
    $child = createRequestDependent($therapist, $owner, 'Lina', 'Nasser');
    $request = acceptPending($therapist, $location, '71 123 456', 'Lina Nasser', ['bookingFor' => 'child', 'bookerName' => 'Maya Nasser']);

    $row = dialogSheetRow($this, $request);
    $values = dialogChoiceValues($row);

    expect($row['needsChoice'])->toBeTrue()
        ->and($values)->toContain((int) $owner->id)
        ->and($values)->toContain((int) $child->id)
        ->and($values)->toContain('create_dependent')
        ->and($row['ownerPatientName'])->toContain('Maya Nasser')
        ->and($row['ownerPatientName'])->toContain('Lina Nasser');

    $patients = Patient::query()->count();
    $this->postJson(dialogAcceptUrl($request), ['choice' => 'book_file:'.EncryptedId::encode((int) $child->id), 'full_name' => 'Lina Nasser'])
        ->assertOk();

    $request->refresh();
    expect(Patient::query()->count())->toBe($patients)
        ->and((int) $request->patient_id)->toBe((int) $child->id)
        ->and((int) AppointmentSchedule::query()->findOrFail($request->appointment_schedule_id)->patient_id)->toBe((int) $child->id);
});

it('HUS-169 creates the dependent with the relationship sent by the dialog', function (string $relationship): void {
    [$therapist, [$location]] = acceptSetUp();
    $owner = createRequestPatient($therapist, '71 123 456', 'Maya', 'Nasser');
    $request = acceptPending($therapist, $location, '71 123 456', 'Sami Nasser', ['bookingFor' => 'other', 'bookerName' => 'Maya Nasser']);

    $this->postJson(dialogAcceptUrl($request), [
        'choice' => 'create_dependent', 'full_name' => 'Sami Nasser', 'relationship' => $relationship, 'relationship_note' => 'Uncle', 'guardian_name' => '',
    ])->assertOk();

    $patient = Patient::query()->findOrFail($request->refresh()->patient_id);
    $link = GuardianPatient::query()->active()->where('patient_id', $patient->id)->sole();
    expect($patient->id)->not->toBe($owner->id)
        ->and($link->guardian_user_id)->toBe($owner->user_id)
        // The optional note is kept with the relationship (AcceptBookingRequestTest "keeps the optional note").
        ->and($link->relationship)->toBe($relationship.' (Uncle)');
})->with(['mother', 'son', 'daughter', 'other']);

it('HUS-169 answers a too long relationship, name, guardian name or note on that field, with nothing saved', function (string $field, int $length): void {
    [$therapist, [$location]] = acceptSetUp();
    createRequestPatient($therapist, '71 123 456');
    $request = acceptPending($therapist, $location, '71 123 456', 'Sami Nasser');
    $patients = Patient::query()->count();

    $this->postJson(dialogAcceptUrl($request), ['choice' => 'create_dependent', 'full_name' => 'Sami Nasser', 'relationship' => 'mother', $field => str_repeat('a', $length)])
        ->assertStatus(422)
        ->assertJsonValidationErrors([$field])
        ->assertJsonMissingValidationErrors(['request']);

    expect(Patient::query()->count())->toBe($patients)
        ->and($request->refresh()->status->value)->toBe('pending');
})->with([
    'relationship' => ['relationship', 101],
    'full name' => ['full_name', 151],
    'guardian name' => ['guardian_name', 151],
    'note' => ['relationship_note', 101],
]);

it('HUS-169 answers a dependent with no relationship on request with the pick message', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    createRequestPatient($therapist, '71 123 456');
    $request = acceptPending($therapist, $location, '71 123 456', 'Sami Nasser');

    $this->postJson(dialogAcceptUrl($request), ['choice' => 'create_dependent', 'full_name' => 'Sami Nasser', 'relationship' => ''])
        ->assertStatus(422)
        ->assertJsonPath('errors.request.0', __('booking.accept.error_relationship'));

    expect($request->refresh()->status->value)->toBe('pending');
});
