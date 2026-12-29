<?php

declare(strict_types=1);

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Core\Support\EncryptedId;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\Actions\ProposeBookingTimeAction;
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
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

function someoneElsePending(User $therapist, TherapistLocation $location, array $overrides = []): BookingRequest
{
    return acceptPending($therapist, $location, '71 123 456', 'Lina Fares', ['bookingFor' => 'child', 'bookerName' => 'Nada Fares', ...$overrides]);
}

function detailsUrl(BookingRequest $request): string
{
    return '/api/physio/booking-requests/'.rawurlencode(EncryptedId::encode((int) $request->id)).'/details';
}

function editDetails(BookingRequest $request, array $body = []): TestResponse
{
    return test()->postJson(
        detailsUrl($request),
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

it('refuses a request that is no longer open', function (BookingRequestStatus $status): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = someoneElsePending($therapist, $location);
    $request->forceFill(['status' => $status->value])->save();

    editDetails($request)->assertUnprocessable()->assertJsonValidationErrorFor('request');

    expect($request->refresh()->full_name)->toBe('Lina Fares');
})->with([BookingRequestStatus::Accepted, BookingRequestStatus::Rejected, BookingRequestStatus::Expired]);

it('ignores the names of a returning request, which are on the patient record', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = someoneElsePending($therapist, $location);
    $request->forceFill(['patient_type' => 'returning'])->save();

    editDetails($request)->assertOk();
    test()->postJson(detailsUrl($request), [])->assertOk();

    expect($request->refresh()->full_name)->toBe('Lina Fares')
        ->and($request->booker_name)->toBe('Nada Fares')
        ->and($request->booking_for)->toBe(BookingForWhom::Child)
        ->and(AuditLog::query()->where('action', 'booking_request.details_edited')->count())->toBe(0);
});

// ─── Day and time ──────────────────────────────────────────────────────────

it('moves a pending request, restarts its response window and sends nothing', function (string $type): void {
    [$therapist, [$location]] = acceptSetUp(['min_notice_hours' => 0]);
    $request = acceptPending($therapist, $location);
    $request->forceFill(['patient_type' => $type, 'original_slot_lost' => true, 'nudged_at' => now()])->save();
    Queue::fake();
    Mail::fake();

    // Today 15:00 is five hours away, sooner than the response window.
    editDetails($request, ['full_name' => 'Rami Khoury', 'booking_for' => 'me', 'date' => '2026-11-02', 'time' => '15:00'])->assertOk();

    $request->refresh();
    $log = AuditLog::query()->where('action', 'booking_request.details_edited')->sole();

    expect($request->date->toDateString())->toBe('2026-11-02')
        ->and(substr((string) $request->start_time, 0, 5))->toBe('15:00')
        ->and($request->status)->toBe(BookingRequestStatus::Pending)
        ->and($request->original_slot_lost)->toBeFalse()
        ->and($request->nudged_at)->toBeNull()
        ->and($request->expires_at->equalTo(now()->addHours(5)))->toBeTrue()
        ->and($log->new_values['changed_fields'])->toBe(['date', 'start_time'])
        ->and([$log->old_values['date'], $log->old_values['start_time']])->toBe(['2026-11-04', '10:00'])
        ->and([$log->new_values['date'], $log->new_values['start_time']])->toBe(['2026-11-02', '15:00']);
    Queue::assertNothingPushed();
    Mail::assertNothingOutgoing();
})->with(['new', 'returning']);

it('saves nothing when the new time is taken', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    acceptPending($therapist, $location, '70 222 333', 'Sara Aoun', ['date' => '2026-11-05', 'startTime' => '11:30', 'verified' => true]);

    editDetails($request, ['booking_for' => 'me', 'date' => '2026-11-05', 'time' => '11:30'])
        ->assertUnprocessable()->assertJsonValidationErrorFor('time');

    $request->refresh();
    expect($request->full_name)->toBe('Rami Khoury')
        ->and($request->date->toDateString())->toBe('2026-11-04')
        ->and(substr((string) $request->start_time, 0, 5))->toBe('10:00')
        ->and(AuditLog::query()->where('action', 'booking_request.details_edited')->count())->toBe(0);
});

it('wants the date and the time together', function (array $body, string $field): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    editDetails($request, ['booking_for' => 'me', ...$body])->assertUnprocessable()->assertJsonValidationErrorFor($field);

    expect($request->refresh()->full_name)->toBe('Rami Khoury');
})->with([
    'no time' => [['date' => '2026-11-05'], 'time'],
    'no date' => [['time' => '11:30'], 'date'],
]);

it('does not check the slot when the time sent is the current one', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    $request->forceFill(['original_slot_lost' => true])->save();
    $expires = $request->refresh()->expires_at;

    editDetails($request, ['booking_for' => 'me', 'date' => '2026-11-04', 'time' => '10:00'])->assertOk();

    expect($request->refresh()->original_slot_lost)->toBeTrue()
        ->and($request->expires_at->equalTo($expires))->toBeTrue();
});

it('edits only the name while a proposed time waits for the patient', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location, overrides: ['verified' => true]);
    app(ProposeBookingTimeAction::class)->execute($request->id, '2026-11-05', '11:30');

    $row = sheetRow($therapist);
    expect($row['editDetails']['fullName'])->toBe('Rami Khoury')
        ->and(array_column($row['editDetails']['options'], 'value'))->toBe(['me'])
        ->and([$row['editDetails']['date'], $row['editDetails']['time']])->toBe([null, null]);

    editDetails($request, ['booking_for' => 'child'])->assertUnprocessable()->assertJsonValidationErrorFor('booking_for');
    editDetails($request, ['booking_for' => 'me', 'date' => '2026-11-05', 'time' => '14:00'])->assertUnprocessable()->assertJsonValidationErrorFor('time');
    expect($request->refresh()->full_name)->toBe('Rami Khoury');

    editDetails($request, ['booking_for' => 'me'])->assertOk();

    expect($request->refresh()->full_name)->toBe('Lea Haddad')
        ->and($request->status)->toBe(BookingRequestStatus::TimeProposed)
        ->and($request->heldTime())->toBe('11:30');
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

it('offers the edit form on every row, without a guardian name when the number has an account', function (): void {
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
    expect(sheetRow($therapist)['editDetails'])->toMatchArray(['fullName' => null, 'bookingFor' => null, 'options' => [], 'guardianName' => null, 'guardianNote' => null, 'date' => '2026-11-04', 'time' => '10:00']);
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
