<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

// These are booking flow tests: the therapist's plan includes online booking.
beforeEach(fn () => allowOnlineBookingOnEveryPlan());

require_once __DIR__.'/../Domains/Booking/Support/CreateRequestTestHelpers.php';

/*
 * "Change time" from the patient account (Flow 1, Phase 3.2). The same rules as the manage link
 * (ChangeAppointmentByPatientAction): cancel cutoff, change limit, slot capacity, no overlap for the
 * same patient, one appointment moved under the lock.
 */

/** Books through the account and answers the encoded ids. */
function portalChangeBook(User $viewer, User $therapist, TherapistLocation $location, string $time = '10:00', ?Patient $for = null): void
{
    test()->actingAs($viewer)->postJson('/api/patient/booking', [
        'therapistId' => EncryptedId::encode((int) $therapist->id),
        'locationId' => EncryptedId::encode((int) $location->id),
        'patientId' => EncryptedId::encode((int) ($for ?? Patient::query()->where('user_id', $viewer->id)->where('therapist_id', $therapist->id)->firstOrFail())->id),
        'date' => '2026-11-04',
        'time' => $time,
        'consent' => true,
        'idempotencyKey' => (string) Str::uuid(),
    ])->assertOk()->assertJsonPath('data.status', 'ok');
}

/** @return array<string, mixed> the account row of this request */
function portalChangeRow(User $viewer, BookingRequest $request): array
{
    $rows = test()->actingAs($viewer)->getJson('/api/patient/booking/mine')->assertOk()->json('data.rows');

    return collect($rows)->first(fn (array $row): bool => EncryptedId::decode($row['requestId']) === (int) $request->id);
}

function portalChange(User $viewer, BookingRequest $request, TherapistLocation $location, string $time, string $date = '2026-11-04'): TestResponse
{
    return test()->actingAs($viewer)->postJson('/api/patient/booking/requests/'.rawurlencode(EncryptedId::encode((int) $request->id)).'/change', [
        'locationId' => EncryptedId::encode((int) $location->id),
        'date' => $date,
        'time' => $time,
    ]);
}

/** @return list<string> start times of the patient's scheduled appointments */
function portalChangeScheduled(Patient $patient): array
{
    return AppointmentSchedule::query()->where('patient_id', $patient->id)->where('status', AppointmentStatus::Scheduled)
        ->orderBy('time')->pluck('time')->map(fn ($t): string => substr((string) $t, 0, 5))->all();
}

it('offers Change on a confirmed booking and moves the one appointment, with the audit and the counter', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    $viewer = User::query()->findOrFail($patient->user_id);
    portalChangeBook($viewer, $therapist, $location);
    $request = BookingRequest::query()->sole();

    $row = portalChangeRow($viewer, $request);
    expect($row['canChange'])->toBeTrue()
        ->and($row['changeLimitReached'])->toBeFalse()
        ->and(EncryptedId::decode($row['change']['therapistId']))->toBe((int) $therapist->id)
        ->and(EncryptedId::decode($row['change']['locationId']))->toBe((int) $location->id)
        ->and($row['change']['date'])->toBe('2026-11-04');

    portalChange($viewer, $request, $location, '11:00')->assertOk()
        ->assertJsonPath('data.status', 'success')
        ->assertJsonPath('data.title', 'Your appointment time has changed. The clinic has been told.')
        ->assertJsonPath('data.retry', false);

    expect(portalChangeScheduled($patient))->toBe(['11:00'])
        ->and(AppointmentSchedule::query()->where('patient_id', $patient->id)->count())->toBe(1)
        ->and($request->fresh()->patient_change_count)->toBe(1)
        ->and(AuditLog::query()->where('action', 'appointment.changed_by_patient')->count())->toBe(1);
});

it('answers that the time is already booked and changes nothing when the same time is sent', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    $viewer = User::query()->findOrFail($patient->user_id);
    portalChangeBook($viewer, $therapist, $location);
    $request = BookingRequest::query()->sole();

    portalChange($viewer, $request, $location, '10:00')->assertOk()->assertJsonPath('data.title', 'That is already your booked time.');

    expect($request->fresh()->patient_change_count)->toBe(0);
});

it('keeps the old time when the new one is full, and asks to pick again', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    $viewer = User::query()->findOrFail($patient->user_id);
    $other = createRequestPatient($therapist, '71 999 888', 'Sara', 'Aoun');
    portalChangeBook($viewer, $therapist, $location);
    portalChangeBook(User::query()->findOrFail($other->user_id), $therapist, $location, '11:00');
    $request = BookingRequest::query()->where('patient_id', $patient->id)->sole();

    portalChange($viewer, $request, $location, '11:00')->assertOk()
        ->assertJsonPath('data.status', 'warning')
        ->assertJsonPath('data.title', 'That time was just taken. Your appointment is unchanged. Pick another time.')
        ->assertJsonPath('data.retry', true);

    expect(portalChangeScheduled($patient))->toBe(['10:00'])
        ->and($request->fresh()->patient_change_count)->toBe(0);
});

it('refuses a time that overlaps another appointment of the same patient, even with room left', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [2]);
    $patient = createRequestPatient($therapist, '71 123 456');
    $viewer = User::query()->findOrFail($patient->user_id);
    portalChangeBook($viewer, $therapist, $location);
    portalChangeBook($viewer, $therapist, $location, '12:00');
    $first = BookingRequest::query()->orderBy('id')->firstOrFail();

    portalChange($viewer, $first, $location, '12:00')->assertOk()
        ->assertJsonPath('data.title', 'You already have an appointment at that time. Your appointment is unchanged.');

    expect(portalChangeScheduled($patient))->toBe(['10:00', '12:00']);
});

it('stops at the therapist change limit and then says to contact the clinic', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['max_patient_changes' => 1]);
    $patient = createRequestPatient($therapist, '71 123 456');
    $viewer = User::query()->findOrFail($patient->user_id);
    portalChangeBook($viewer, $therapist, $location);
    $request = BookingRequest::query()->sole();

    portalChange($viewer, $request, $location, '11:00')->assertOk()->assertJsonPath('data.status', 'success');

    $row = portalChangeRow($viewer, $request);
    expect($row['canChange'])->toBeFalse()->and($row['changeLimitReached'])->toBeTrue();

    portalChange($viewer, $request, $location, '12:00')->assertOk()
        ->assertJsonPath('data.title', 'This can no longer be changed here. Please contact the clinic.');

    expect(portalChangeScheduled($patient))->toBe(['11:00']);
});

it('refuses a change inside the cancel cutoff and offers none', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    $viewer = User::query()->findOrFail($patient->user_id);
    portalChangeBook($viewer, $therapist, $location);
    $request = BookingRequest::query()->sole();

    // 12 hours before 10:00 on 4 Nov (Beirut) has passed.
    $this->travelTo(CarbonImmutable::parse('2026-11-04 07:00', 'Asia/Beirut'));

    expect(portalChangeRow($viewer, $request)['canChange'])->toBeFalse();
    portalChange($viewer, $request, $location, '15:00')->assertOk()->assertJsonPath('data.status', 'warning');
    expect(portalChangeScheduled($patient))->toBe(['10:00']);
});

it('lets a guardian change a dependent booking, and nobody else', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $parent = createRequestPatient($therapist, '71 123 456');
    $child = createRequestDependent($therapist, $parent);
    $viewer = User::query()->findOrFail($parent->user_id);
    portalChangeBook($viewer, $therapist, $location, '10:00', $child);
    $request = BookingRequest::query()->sole();

    $stranger = User::query()->findOrFail(createRequestPatient($therapist, '71 555 444', 'Omar', 'Saleh')->user_id);
    portalChange($stranger, $request, $location, '11:00')->assertOk()->assertJsonPath('data.status', 'warning');
    expect(portalChangeScheduled($child))->toBe(['10:00']);

    portalChange($viewer, $request, $location, '11:00')->assertOk()->assertJsonPath('data.status', 'success');
    expect(portalChangeScheduled($child))->toBe(['11:00']);
});

it('keeps the 422 field names, answers in Arabic, and refuses a therapist', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    $viewer = User::query()->findOrFail($patient->user_id);
    portalChangeBook($viewer, $therapist, $location);
    $request = BookingRequest::query()->sole();
    $url = '/api/patient/booking/requests/'.rawurlencode(EncryptedId::encode((int) $request->id)).'/change';

    $this->actingAs($viewer)->postJson($url, ['date' => '4/11/2026', 'time' => '11am'])
        ->assertUnprocessable()->assertJsonValidationErrors(['locationId', 'date', 'time']);

    // The account language comes from the encrypted tl_locale cookie, read on /api only with a Referer (Sanctum).
    $this->withCredentials()->withCookie('tl_locale', 'ar')->withHeader('Referer', config('app.url'));
    portalChange($viewer, $request, $location, '10:00')->assertOk()
        ->assertJsonPath('data.title', __('booking.manage.notice_unchanged', [], 'ar'));
    expect(__('booking.manage.notice_unchanged', [], 'ar'))->not->toBe('That is already your booked time.');

    $this->actingAs($therapist)->postJson($url, ['locationId' => 'x', 'date' => '2026-11-04', 'time' => '11:00'])->assertForbidden();
});
