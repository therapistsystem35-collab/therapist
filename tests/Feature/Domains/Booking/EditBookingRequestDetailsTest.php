<?php

declare(strict_types=1);

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Core\Support\EncryptedId;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\AcceptBookingRequestResult as R;
use App\Domains\Booking\Enums\BookingAcceptResolution as Choice;
use App\Domains\Booking\Enums\BookingForWhom;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingPatientResolver;
use App\Domains\Booking\Services\BookingRequestSheetService;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

function someoneElsePending(User $therapist, App\Domains\Therapists\Models\TherapistLocation $location, array $overrides = []): BookingRequest
{
    return acceptPending($therapist, $location, '71 123 456', 'Lina Fares', ['bookingFor' => 'child', 'bookerName' => 'Nada Fares', ...$overrides]);
}

function editDetails(BookingRequest $request, array $body = []): TestResponse
{
    return test()->postJson(
        '/api/physio/booking-requests/'.rawurlencode(EncryptedId::encode((int) $request->id)).'/details',
        ['full_name' => 'Lea Haddad', 'booking_for' => 'parent', 'guardian_name' => 'Maya Haddad', ...$body],
    );
}

function sheetRow(User $therapist): array
{
    return app(BookingRequestSheetService::class)->rows($therapist->id)[0];
}

// ─── Saving ────────────────────────────────────────────────────────────────

it('saves the patient name, relationship and guardian name, encrypted, and leaves the phone alone', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = someoneElsePending($therapist, $location);
    $phone = DB::table('booking_requests')->where('id', $request->id)->value('phone_hash');

    editDetails($request)->assertOk();

    $request->refresh();
    $raw = DB::table('booking_requests')->where('id', $request->id)->first();

    expect($request->full_name)->toBe('Lea Haddad')
        ->and($request->booker_name)->toBe('Maya Haddad')
        ->and($request->booking_for)->toBe(BookingForWhom::Parent)
        ->and($request->status)->toBe(BookingRequestStatus::Pending)
        ->and($raw->full_name)->not->toContain('Lea')
        ->and($raw->booker_name)->not->toContain('Maya')
        ->and($raw->phone_hash)->toBe($phone)
        ->and($request->phone_e164)->toBe('+96171123456');
});

it('audits which fields changed and never the names or the phone', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = someoneElsePending($therapist, $location);

    editDetails($request, ['booking_for' => 'child'])->assertOk();

    $log = AuditLog::query()->where('action', 'booking_request.details_edited')->sole();

    expect($log->user_id)->toBe($therapist->id)
        ->and($log->actor_type)->toBe(AuditActorType::Therapist)
        ->and($log->entity_id)->toBe($request->id)
        ->and($log->new_values['changed_fields'])->toBe(['full_name', 'booker_name'])
        ->and(json_encode($log->new_values))->not->toContain('Lea')->not->toContain('Maya')->not->toContain('+961');
});

it('writes no audit entry when nothing changed', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = someoneElsePending($therapist, $location);

    editDetails($request, ['full_name' => 'Lina Fares', 'booking_for' => 'child', 'guardian_name' => 'Nada Fares'])->assertOk();

    expect(AuditLog::query()->where('action', 'booking_request.details_edited')->count())->toBe(0);
});

it('sends nothing when details are edited', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = someoneElsePending($therapist, $location);
    Queue::fake();
    Mail::fake();

    editDetails($request)->assertOk();

    Queue::assertNothingPushed();
    Mail::assertNothingOutgoing();
});

it('rejects a bad name, a "me" relationship and a missing guardian name', function (array $body, string $field): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = someoneElsePending($therapist, $location);

    editDetails($request, $body)->assertUnprocessable()->assertJsonValidationErrorFor($field);

    expect($request->refresh()->full_name)->toBe('Lina Fares')->and($request->booker_name)->toBe('Nada Fares');
})->with([
    'digits in the patient name' => [['full_name' => 'Lea 123'], 'full_name'],
    'empty patient name' => [['full_name' => ''], 'full_name'],
    'relationship me' => [['booking_for' => 'me'], 'booking_for'],
    'no guardian name' => [['guardian_name' => ''], 'guardian_name'],
    'digits in the guardian name' => [['guardian_name' => '71123456'], 'guardian_name'],
]);

// ─── Refusals ──────────────────────────────────────────────────────────────

it('refuses another therapist and changes nothing', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = someoneElsePending($therapist, $location);

    [$other] = acceptSetUp();
    $this->actingAs($other);
    editDetails($request)->assertUnprocessable()->assertJsonValidationErrorFor('request');

    expect($request->refresh()->full_name)->toBe('Lina Fares')
        ->and(AuditLog::query()->where('action', 'booking_request.details_edited')->count())->toBe(0);
});

it('refuses a request that is no longer pending', function (BookingRequestStatus $status): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = someoneElsePending($therapist, $location);
    $request->forceFill(['status' => $status->value])->save();

    editDetails($request)->assertUnprocessable()->assertJsonValidationErrorFor('request');

    expect($request->refresh()->full_name)->toBe('Lina Fares');
})->with([BookingRequestStatus::Accepted, BookingRequestStatus::Rejected, BookingRequestStatus::Expired, BookingRequestStatus::TimeProposed]);

it('refuses a returning request, whose name is on the patient record', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = someoneElsePending($therapist, $location);
    $request->forceFill(['patient_type' => 'returning'])->save();

    editDetails($request)->assertUnprocessable()->assertJsonValidationErrorFor('request');

    expect($request->refresh()->full_name)->toBe('Lina Fares');
});

it('edits the patient name of a "me" request without asking for a guardian', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    editDetails($request, ['booking_for' => 'me', 'guardian_name' => ''])->assertOk();

    $request->refresh();
    expect($request->full_name)->toBe('Lea Haddad')
        ->and($request->booker_name)->toBeNull()
        ->and($request->booking_for?->value ?? 'me')->toBe('me')
        ->and(AuditLog::query()->where('action', 'booking_request.details_edited')->sole()->new_values['changed_fields'])->toBe(['full_name']);
});

it('can turn a "me" request into one for a child, with the guardian name', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    editDetails($request, ['booking_for' => 'child', 'guardian_name' => ''])->assertUnprocessable()->assertJsonValidationErrorFor('guardian_name');
    editDetails($request, ['booking_for' => 'child'])->assertOk();

    expect($request->refresh()->booking_for)->toBe(BookingForWhom::Child)
        ->and($request->booker_name)->toBe('Maya Haddad')
        ->and(app(BookingPatientResolver::class)->options($request)->choices)->toBe([Choice::CreateDependent]);
});

// ─── Accept uses the new values; existing records stay ──────────────────────

it('accepts with the edited patient and guardian names', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = someoneElsePending($therapist, $location);
    editDetails($request)->assertOk();

    $row = sheetRow($therapist);
    expect($row['accept']['name'])->toBe('Lea Haddad')->and($row['accept']['guardianName'])->toBe('Maya Haddad');

    $result = app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id, Choice::CreateDependent, 'daughter'));

    $patient = Patient::query()->sole();
    $child = User::query()->findOrFail($patient->user_id);
    $guardian = User::query()->findOrFail(GuardianPatient::query()->sole()->guardian_user_id);

    expect($result->status)->toBe(R::ACCEPTED)
        ->and([$child->first_name, $child->last_name, $child->phone])->toBe(['Lea', 'Haddad', null])
        ->and([$guardian->first_name, $guardian->last_name, $guardian->phone])->toBe(['Maya', 'Haddad', '+96171123456']);
});

it('leaves existing user, patient and guardian records unchanged, and ignores a guardian name when the number has an account', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $owner = User::factory()->patient()->create(['first_name' => 'Nada', 'last_name' => 'Fares', 'phone' => '+96171123456']);
    $child = Patient::factory()->create(['user_id' => User::factory()->patient()->create(['first_name' => 'Lina', 'last_name' => 'Fares', 'phone' => null])->id, 'therapist_id' => $therapist->id]);
    GuardianPatient::factory()->create(['guardian_user_id' => $owner->id, 'patient_id' => $child->id, 'relationship' => 'mother']);
    $request = someoneElsePending($therapist, $location);
    $snapshot = fn (): array => [
        DB::table('users')->where('role', 'patient')->orderBy('id')->get()->toJson(),
        DB::table('patients')->orderBy('id')->get()->toJson(),
        DB::table((new GuardianPatient)->getTable())->orderBy('id')->get()->toJson(),
    ];
    $before = $snapshot();

    editDetails($request, ['guardian_name' => 'Someone Else'])->assertOk();

    expect($snapshot())->toBe($before)
        ->and($request->refresh()->booker_name)->toBe('Nada Fares')
        ->and($request->full_name)->toBe('Lea Haddad');
});

// ─── The sheet row ─────────────────────────────────────────────────────────

it('offers the edit form on every new patient row, without a guardian name when the number has an account', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = someoneElsePending($therapist, $location);

    $details = sheetRow($therapist)['editDetails'];
    expect($details['fullName'])->toBe('Lina Fares')
        ->and($details['bookingFor'])->toBe('child')
        ->and($details['guardianName'])->toBe('Nada Fares')
        ->and($details['guardianNote'])->toBeNull()
        ->and(array_column($details['options'], 'value'))->toBe(['child', 'parent', 'other']);

    User::factory()->patient()->create(['phone' => '+96171123456']);

    $details = sheetRow($therapist)['editDetails'];
    expect($details['guardianName'])->toBeNull()->and($details['guardianNote'])->not->toBeNull();

    $request->forceFill(['booking_for' => 'me', 'booker_name' => null])->save();
    $details = sheetRow($therapist)['editDetails'];
    expect($details['bookingFor'])->toBe('me')
        ->and(array_column($details['options'], 'value'))->toBe(['me', 'child', 'parent', 'other']);

    $request->forceFill(['patient_type' => 'returning'])->save();
    expect(sheetRow($therapist)['editDetails'])->toBeNull();
});

// ─── No new patient on the booker's number ─────────────────────────────────

it('offers only Create as dependent for someone else when the number has no account', function (string $for): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = someoneElsePending($therapist, $location, ['bookingFor' => $for]);

    expect(app(BookingPatientResolver::class)->options($request)->choices)->toBe([Choice::CreateDependent])
        ->and(array_column(sheetRow($therapist)['accept']['choices'], 'value'))->toBe(['create_dependent']);
})->with(['child', 'parent', 'other']);

it('refuses Create new on the server for someone else when the number has no account', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = someoneElsePending($therapist, $location);

    $this->postJson('/api/physio/booking-requests/'.rawurlencode(EncryptedId::encode((int) $request->id)).'/accept', ['choice' => 'create_new', 'full_name' => 'Lina Fares'])
        ->assertUnprocessable()->assertJsonValidationErrorFor('request');

    expect(Patient::query()->count())->toBe(0)
        ->and(User::query()->where('phone', '+96171123456')->count())->toBe(0)
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Pending);
});
