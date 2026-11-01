<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingRequestSheetService;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\BookingRequestsSheet;
use App\Filament\Physio\Pages\Appointments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';
require_once __DIR__.'/Support/AcceptTestHelpers.php';
require_once __DIR__.'/Support/AvailabilityTestHelpers.php';

/**
 * Spec 7.2 (new patient path) and 10, 15.4.10: a new patient request on a phone that already has a file with
 * this therapist is saved like any other and gets the same answer. The therapist sees the file number on the
 * request, and the pending sheet never names an account that is not this therapist's patient.
 */
function phoneFileSubmitNew(string $slug, string $phone, string $name = 'Someone New'): void
{
    test()->get("/book/{$slug}");
    test()->post("/book/{$slug}/type", ['patient_type' => 'new']);
    test()->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00']);
    publicFlowNewDetails($slug, $name, $phone)->assertRedirect(route('booking.public.review', ['slug' => $slug]));
}

/** The done page of one full public new patient flow, with every token and nonce blanked. */
function phoneFileDonePage(string $slug, string $phone): string
{
    test()->flushSession();
    phoneFileSubmitNew($slug, $phone, 'Same Name');
    test()->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''])
        ->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    $html = test()->get("/book/{$slug}/done")->assertOk()->getContent();

    return (string) preg_replace('/[A-Za-z0-9_+\/=\-]{24,}/', 'X', $html);
}

// ─── Part 1: saved like any other new patient request ──────────────────────

it('saves a new patient on the phone of this therapist patient as a normal pending request', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');

    $result = createRequestSubmit($therapist, $location);

    $request = BookingRequest::query()->sole();

    expect($result->status)->toBe(R::PENDING)
        ->and($result->plainToken)->toHaveLength(48)
        ->and($request->patient_id)->toBeNull()
        ->and($request->phone_owner_user_id)->toBe($patient->user_id)
        ->and($request->patient_type->value)->toBe('new')
        ->and(AppointmentSchedule::query()->count())->toBe(0)
        ->and(Patient::query()->count())->toBe(1);

    $log = AuditLog::query()->where('action', 'booking_request.created')->sole();

    expect($log->new_values)->toMatchArray(['patient_type' => 'new', 'phone_has_file' => true]);
});

it('saves a new patient on the phone of an active guardian of this therapist dependent, even without a file of their own here', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $guardian = User::factory()->patient()->create(['phone' => '+96171123456']);
    $child = Patient::factory()->create(['user_id' => User::factory()->patient()->create(['phone' => null])->id, 'therapist_id' => $therapist->id]);
    GuardianPatient::factory()->create(['guardian_user_id' => $guardian->id, 'patient_id' => $child->id, 'relationship' => 'mother']);
    createRequestPhone($therapist, '71 123 456');

    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::PENDING)
        ->and(BookingRequest::query()->sole()->phone_owner_user_id)->toBe($guardian->id)
        ->and(AuditLog::query()->where('action', 'booking_request.created')->sole()->new_values)->toMatchArray(['phone_has_file' => true]);
});

it('gives a file phone and a plain phone the same result and the same shape', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [3]);
    createRequestPatient($therapist, '71 123 456');

    createRequestPhone($therapist, '71 123 456');
    $withFile = createRequestSubmit($therapist, $location);
    createRequestPhone($therapist, '71 999 888');
    $without = createRequestSubmit($therapist, $location);

    expect($withFile->status)->toBe($without->status)->toBe(R::PENDING)
        ->and(array_keys((array) $withFile))->toBe(array_keys((array) $without))
        ->and($withFile->plainToken)->toHaveLength(48)
        ->and($without->plainToken)->toHaveLength(48)
        ->and($withFile->nextSlots)->toBe($without->nextSlots)
        ->and($withFile->errors)->toBe($without->errors)
        ->and(AuditLog::query()->where('action', 'booking_request.created')->get()->filter(fn ($log): bool => array_key_exists('phone_has_file', (array) $log->new_values))->count())->toBe(1);
});

it('serves a byte identical done page whether or not the phone has a file', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(capacities: [3]);
    createRequestPatient($therapist, '71 777 888', 'Ahmad', 'Nasser');

    $withFile = phoneFileDonePage($slug, '71 777 888');
    $without = phoneFileDonePage($slug, '71 555 444');

    expect(BookingRequest::query()->count())->toBe(2)
        ->and($withFile)->toContain('Request sent')
        ->and($withFile)->not->toContain('already linked')->not->toContain('Ahmad')->not->toContain('Nasser')
        ->and($withFile)->toBe($without);
});

it('still allows a new patient when the phone belongs only to a patient of another therapist', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$other] = availabilityScenario();
    createRequestPatient($other, '71 555 111', 'Zed', 'Elsewhere');
    createRequestPhone($therapist, '71 555 111');

    $result = createRequestSubmit($therapist, $location);

    expect($result->status)->toBe(R::PENDING)
        ->and(BookingRequest::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'booking_request.created')->sole()->new_values)->not->toHaveKey('phone_has_file');
});

it('allows a new patient when the owner has an account but no file here, a deleted file, or only a revoked guardian link', function (): void {
    [$therapist, [$location]] = createRequestSetUp();

    User::factory()->patient()->create(['phone' => '+96171111001']);
    createRequestPhone($therapist, '71 111 001');
    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::PENDING);

    $deleted = createRequestPatient($therapist, '71 111 002');
    $deleted->delete();
    createRequestPhone($therapist, '71 111 002');
    expect(createRequestSubmit($therapist, $location, ['startTime' => '11:00'])->status)->toBe(R::PENDING);

    $guardian = User::factory()->patient()->create(['phone' => '+96171111003']);
    $child = Patient::factory()->create(['user_id' => User::factory()->patient()->create(['phone' => null])->id, 'therapist_id' => $therapist->id]);
    GuardianPatient::factory()->create(['guardian_user_id' => $guardian->id, 'patient_id' => $child->id, 'relationship' => 'mother', 'revoked_at' => now()]);
    createRequestPhone($therapist, '71 111 003');
    expect(createRequestSubmit($therapist, $location, ['startTime' => '12:00'])->status)->toBe(R::PENDING);

    $flags = AuditLog::query()->where('action', 'booking_request.created')->get()->filter(fn ($log): bool => array_key_exists('phone_has_file', (array) $log->new_values));

    expect($flags)->toHaveCount(0);
});

it('holds a file phone to the one pending request per phone limit like any other phone', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [3]);
    createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');

    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::PENDING)
        ->and(createRequestSubmit($therapist, $location, ['startTime' => '14:00'])->status)->toBe(R::ALREADY_PENDING)
        ->and(BookingRequest::query()->count())->toBe(1);
});

it('counts file phone requests toward the link pause at thirty live pending requests', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [10]);
    createRequestPatient($therapist, '71 123 456');

    BookingRequest::factory()->count(29)->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => $location->id,
        'status' => BookingRequestStatus::Pending->value, 'expires_at' => now()->addHours(5), 'date' => '2026-11-20',
    ]);

    createRequestPhone($therapist, '71 123 456');
    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::PENDING);

    createRequestPhone($therapist, '71 999 888');
    expect(createRequestSubmit($therapist, $location, ['startTime' => '15:00'])->status)->toBe(R::LINK_PAUSED);
});

it('adds no failed file match for a file phone and leaves the returning path alone', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [3]);
    $patient = createRequestPatient($therapist, '71 123 456');
    $phone = createRequestPhone($therapist, '71 123 456');

    createRequestSubmit($therapist, $location);

    expect(BookingRateLimits::fileMatchLocked((int) $therapist->id, $phone->hash, BookingRateLimits::ipHash('198.51.100.7')))->toBeFalse();

    $direct = createRequestSubmit($therapist, $location, [
        'patientType' => BookingPatientType::Returning, 'fileNumber' => $patient->file_no, 'fullName' => null, 'startTime' => '14:00',
    ]);

    expect($direct->status)->toBe(R::CONFIRMED)
        ->and(AppointmentSchedule::query()->sole()->patient_id)->toBe($patient->id)
        ->and(AuditLog::query()->where('action', 'booking_request.confirmed_direct')->sole()->new_values)->not->toHaveKey('phone_has_file');
});

// ─── Part 2: privacy on the therapist side ─────────────────────────────────












