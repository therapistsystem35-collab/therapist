<?php

declare(strict_types=1);

use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\Actions\PurgeBookingRequestDataAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\AcceptBookingRequestResult as A;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\Enums\BookingAcceptResolution as Choice;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Support\BookingIntake;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\BookingRequestsSheet;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';
require_once __DIR__.'/Support/AcceptTestHelpers.php';

function fullIntake(): array
{
    return [
        'main_complaint' => 'Lower back pain after lifting',
        'pain_areas' => ['lower_back', 'knee_left'],
        'pain_level' => '6',
        'progression' => 'worse',
        'medical_history' => 'Disc surgery 2019',
        'allergies' => 'Penicillin',
        'medications' => 'Ibuprofen as needed',
    ];
}

function acceptNow(BookingRequest $request, Choice $choice = Choice::Auto, ?string $relationship = null): A
{
    test()->actingAs(User::query()->findOrFail($request->therapist_id));

    return app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id, $choice, $relationship));
}

// ─── Public step 6 ─────────────────────────────────────────────────────────

it('shows the intake step after identity with every field, skip always visible, and goes to review', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(['intake_enabled' => true]);
    publicFlowPickSlot($slug);
    publicFlowVerify($slug, $therapist->id);
    $this->post("/book/{$slug}/identity", ['choice' => 'new', 'full_name' => 'Rami Khoury'])->assertRedirect(route('booking.public.intake', ['slug' => $slug]));

    $page = $this->get("/book/{$slug}/intake");

    $page->assertOk()
        ->assertSee('name="main_complaint"', false)->assertSee('name="pain_areas[]"', false)->assertSee('name="pain_level"', false)
        ->assertSee('name="medical_history"', false)->assertSee('name="allergies"', false)->assertSee('name="medications"', false)
        ->assertSee('Skip for now')->assertSee('Lower back')->assertSee('Left knee')
        ->assertDontSee('name="progression"', false);
});

it('shows the progression question to returning patients only', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(['intake_enabled' => true]);
    $patient = createRequestPatient($therapist, '71 123 456');
    publicFlowPickSlot($slug, 'returning');
    publicFlowVerify($slug, $therapist->id);
    $this->post("/book/{$slug}/identity", ['choice' => 'patient:'.$patient->id])->assertRedirect(route('booking.public.intake', ['slug' => $slug]));

    $this->get("/book/{$slug}/intake")->assertSee('name="progression"', false)->assertSee('Since your last visit');
});

it('skips the step entirely when the therapist turned intake off, even for a posted form', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(['intake_enabled' => false]);
    publicFlowPickSlot($slug);
    publicFlowVerify($slug, $therapist->id);
    $this->post("/book/{$slug}/identity", ['choice' => 'new', 'full_name' => 'Rami Khoury'])->assertRedirect(route('booking.public.review', ['slug' => $slug]));

    $this->get("/book/{$slug}/intake")->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    $this->post("/book/{$slug}/intake", fullIntake())->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '']);

    expect(BookingRequest::query()->sole()->intake)->toBeNull();
});

it('skip for now continues with no intake stored', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(['intake_enabled' => true]);
    publicFlowPickSlot($slug);
    publicFlowVerify($slug, $therapist->id);
    $this->post("/book/{$slug}/identity", ['choice' => 'new', 'full_name' => 'Rami Khoury']);

    $this->post("/book/{$slug}/intake", ['skip' => '1', 'main_complaint' => 'ignored on skip'])->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    $this->get("/book/{$slug}/review")->assertOk();
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''])->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    expect(BookingRequest::query()->sole()->intake)->toBeNull();
});

it('does not ask again once answered, and review is reachable only after the step', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(['intake_enabled' => true]);
    publicFlowPickSlot($slug);
    publicFlowVerify($slug, $therapist->id);
    $this->post("/book/{$slug}/identity", ['choice' => 'new', 'full_name' => 'Rami Khoury']);

    $this->get("/book/{$slug}/review")->assertRedirect(route('booking.public.intake', ['slug' => $slug]));

    $this->post("/book/{$slug}/intake", ['main_complaint' => 'Neck pain'])->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    $this->get("/book/{$slug}/review")->assertOk();
    $this->get("/book/{$slug}/intake")->assertSee('Neck pain');
});

it('stores the cleaned intake encrypted on the request and keeps pain fields there', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(['intake_enabled' => true]);
    publicFlowPickSlot($slug);
    publicFlowVerify($slug, $therapist->id);
    $this->post("/book/{$slug}/identity", ['choice' => 'new', 'full_name' => 'Rami Khoury']);
    $this->post("/book/{$slug}/intake", fullIntake());
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '']);

    $request = BookingRequest::query()->sole();
    $raw = (string) DB::table('booking_requests')->where('id', $request->id)->value('intake');

    // A new patient has no progression, so it is dropped.
    expect($request->intake)->toEqual([
        'main_complaint' => 'Lower back pain after lifting',
        'pain_areas' => ['lower_back', 'knee_left'],
        'pain_level' => 6,
        'medical_history' => 'Disc surgery 2019',
        'allergies' => 'Penicillin',
        'medications' => 'Ibuprofen as needed',
    ])
        ->and($raw)->not->toContain('Penicillin')->not->toContain('Lower back')
        ->and(json_decode($raw, true))->toBeNull();
});

it('renders the intake step in Arabic with right to left', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(['intake_enabled' => true]);
    publicFlowPickSlot($slug);
    publicFlowVerify($slug, $therapist->id);
    $this->post("/book/{$slug}/identity", ['choice' => 'new', 'full_name' => 'Rami Khoury']);

    $this->get("/book/{$slug}/intake?lang=ar")->assertSee('dir="rtl"', false)->assertSee('تخطَّ الآن')->assertSee('أسفل الظهر');
});

// ─── Sanitizer ─────────────────────────────────────────────────────────────

it('cleans intake input', function (): void {
    $clean = BookingIntake::sanitize([
        'main_complaint' => "  Back\tpain \r\n\r\n\r\n\r\nworse at night\x07  ",
        'pain_areas' => ['lower_back', 'lower_back', 'not_an_area', 5, ['x']],
        'pain_level' => '11',
        'progression' => 'worse',
        'medical_history' => str_repeat('a', 1500),
        'allergies' => '   ',
        'medications' => ['array'],
        'unknown' => 'dropped',
    ], returning: false);

    expect($clean['main_complaint'])->toBe("Back pain\n\nworse at night")
        ->and($clean['pain_areas'])->toBe(['lower_back'])
        ->and($clean)->not->toHaveKeys(['pain_level', 'progression', 'allergies', 'medications', 'unknown'])
        ->and(mb_strlen($clean['medical_history']))->toBe(1000);
});

it('keeps progression for a returning patient, validates pain level, and returns null when empty', function (): void {
    expect(BookingIntake::sanitize(['progression' => 'better', 'pain_level' => '0'], true))->toBe(['pain_level' => 0, 'progression' => 'better'])
        ->and(BookingIntake::sanitize(['progression' => 'sideways', 'pain_level' => '3.5'], true))->toBeNull()
        ->and(BookingIntake::sanitize(['pain_level' => '-1'], true))->toBeNull()
        ->and(BookingIntake::sanitize([], false))->toBeNull()
        ->and(BookingIntake::sanitize(null, false))->toBeNull();
});

it('maps intake to patient fields exactly as spec 11.1 step 6 says', function (): void {
    expect(BookingIntake::patientFields(['medical_history' => 'Disc surgery', 'allergies' => 'Penicillin', 'medications' => 'Ibuprofen', 'main_complaint' => 'Back pain', 'pain_level' => 5, 'pain_areas' => ['neck'], 'progression' => 'same']))
        ->toBe(['pmh' => "Disc surgery\nAllergies: Penicillin", 'referral_medication' => 'Ibuprofen', 'note' => 'Back pain'])
        ->and(BookingIntake::patientFields(['allergies' => 'Nuts']))->toBe(['pmh' => 'Allergies: Nuts'])
        ->and(BookingIntake::patientFields(['pain_level' => 4]))->toBe([]);
});

// ─── Mapping on accept (spec 11.1 step 6, rule 6) ──────────────────────────

/**
 * A pending request with intake, through the real action.
 */
function pendingWithIntake(App\Domains\Users\Models\User $therapist, App\Domains\Therapists\Models\TherapistLocation $location, string $phone = '71 123 456', array $overrides = []): BookingRequest
{
    createRequestVerify($therapist, $phone);
    $result = createRequestSubmit($therapist, $location, array_merge(['intake' => fullIntake()], $overrides));
    expect($result->status)->toBe(R::PENDING);

    return BookingRequest::query()->findOrFail($result->request->id);
}

it('copies intake into the patient row the accept created and nothing else', function (): void {
    [$therapist, [$location]] = acceptSetUp(['intake_enabled' => true]);
    $request = pendingWithIntake($therapist, $location);

    expect(acceptNow($request)->status)->toBe(A::ACCEPTED);

    $patient = Patient::query()->sole();
    expect($patient->pmh)->toBe("Disc surgery 2019\nAllergies: Penicillin")
        ->and($patient->referral_medication)->toBe('Ibuprofen as needed')
        ->and($patient->note)->toBe('Lower back pain after lifting')
        ->and($patient->clinical_note)->toBeNull()
        ->and($patient->diagnosis)->toBeNull()
        ->and($patient->family_history)->toBeNull();

    // Pain area, level and progression stay on the request only.
    $row = (array) DB::table('patients')->where('id', $patient->id)->first();
    expect(json_encode($row))->not->toContain('lower_back')->not->toContain('knee_left')
        ->and($request->refresh()->intake['pain_level'])->toBe(6);
});

it('writes the mapped fields encrypted at rest', function (): void {
    [$therapist, [$location]] = acceptSetUp(['intake_enabled' => true]);
    $request = pendingWithIntake($therapist, $location);
    acceptNow($request);

    $raw = DB::table('patients')->where('therapist_id', $therapist->id)->first();

    expect((string) $raw->pmh)->not->toContain('Penicillin')
        ->and((string) $raw->note)->not->toContain('Lower back')
        ->and((string) $raw->referral_medication)->not->toContain('Ibuprofen');
});

it('copies intake into a dependent created by the accept', function (): void {
    [$therapist, [$location]] = acceptSetUp(['intake_enabled' => true]);
    User::factory()->patient()->create(['first_name' => 'Nada', 'middle_name' => null, 'last_name' => 'Fares', 'phone' => '+96171123456']);
    $request = pendingWithIntake($therapist, $location, '71 123 456', ['fullName' => 'Karim Fares']);

    expect(acceptNow($request, Choice::CreateDependent, 'mother')->status)->toBe(A::ACCEPTED);

    expect(Patient::query()->sole()->note)->toBe('Lower back pain after lifting');
});

it('copies intake when linking an existing user creates a new patient row for this therapist', function (): void {
    [$therapist, [$location]] = acceptSetUp(['intake_enabled' => true]);
    User::factory()->patient()->create(['first_name' => 'Nada', 'middle_name' => null, 'last_name' => 'Fares', 'phone' => '+96171123456']);
    $request = pendingWithIntake($therapist, $location, '71 123 456', ['fullName' => 'Karim Fares']);

    expect(acceptNow($request, Choice::LinkExisting)->status)->toBe(A::ACCEPTED);

    expect(Patient::query()->sole()->pmh)->toContain('Allergies: Penicillin');
});

it('never writes intake into a restored or already linked patient row', function (): void {
    [$therapist, [$location]] = acceptSetUp(['intake_enabled' => true], [2]);
    $old = createRequestPatient($therapist, '71 123 456', 'Nada', 'Fares');
    $old->forceFill(['note' => 'Original note', 'pmh' => 'Original history', 'referral_medication' => 'Original meds'])->save();
    $old->delete();
    $request = pendingWithIntake($therapist, $location, '71 123 456', ['fullName' => 'Karim Fares']);

    // Restore through link existing.
    acceptNow($request, Choice::LinkExisting);

    $restored = Patient::query()->findOrFail($old->id);
    expect($restored->note)->toBe('Original note')
        ->and($restored->pmh)->toBe('Original history')
        ->and($restored->referral_medication)->toBe('Original meds');

    // Link existing again on an active row: still untouched.
    $second = pendingWithIntake($therapist, $location, '71 123 456', ['fullName' => 'Karim Fares', 'startTime' => '12:00']);
    acceptNow($second, Choice::LinkExisting);

    expect(Patient::query()->findOrFail($old->id)->note)->toBe('Original note');
});

it('never writes intake into a returning patient file, on accept or direct confirm', function (): void {
    [$therapist, [$location]] = acceptSetUp(['intake_enabled' => true], [2]);
    $patient = createRequestPatient($therapist, '71 123 456');
    $patient->forceFill(['note' => 'Clinic note', 'pmh' => 'Clinic history'])->save();
    createRequestVerify($therapist, '71 123 456');

    $direct = createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'patientId' => $patient->id, 'fullName' => null, 'intake' => fullIntake()]);

    expect($direct->status)->toBe(R::CONFIRMED)
        ->and($patient->refresh()->note)->toBe('Clinic note')->and($patient->pmh)->toBe('Clinic history')
        // The request keeps the intake, including the returning only progression.
        ->and($direct->request->refresh()->intake['progression'])->toBe('worse');

    // A returning request that went pending (file deleted) and is accepted on the still active file.
    $pending = BookingRequest::factory()->returning($patient->id)->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => $location->id, 'phone_e164' => '+96171123456',
        'phone_hash' => $direct->request->phone_hash, 'date' => '2026-11-06', 'start_time' => '10:00:00', 'full_name' => null, 'duration_min' => 45,
        'status' => 'pending', 'expires_at' => now()->addHours(10), 'intake' => fullIntake(),
    ]);
    acceptNow($pending);

    expect($patient->refresh()->note)->toBe('Clinic note');
});

it('copies only the parts that were given', function (): void {
    [$therapist, [$location]] = acceptSetUp(['intake_enabled' => true]);
    $request = pendingWithIntake($therapist, $location, '71 123 456', ['intake' => ['allergies' => 'Nuts']]);

    acceptNow($request);

    $patient = Patient::query()->sole();
    expect($patient->pmh)->toBe('Allergies: Nuts')->and($patient->note)->toBeNull()->and($patient->referral_medication)->toBeNull();
});

it('copies nothing when the request has no intake', function (): void {
    [$therapist, [$location]] = acceptSetUp(['intake_enabled' => true]);
    createRequestVerify($therapist, '71 123 456');
    $request = BookingRequest::query()->findOrFail(createRequestSubmit($therapist, $location)->request->id);

    acceptNow($request);

    $patient = Patient::query()->sole();
    expect($patient->pmh)->toBeNull()->and($patient->note)->toBeNull();
});

it('does not copy intake when the accept stops and rolls back', function (): void {
    [$therapist, [$location]] = acceptSetUp(['intake_enabled' => true]);
    $request = pendingWithIntake($therapist, $location);
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');

    expect(acceptNow($request)->status)->toBe(A::SLOT_FULL)->and(Patient::query()->count())->toBe(0);
});

// ─── Sheet and purge ───────────────────────────────────────────────────────

it('shows the intake summary in the pending sheet, expandable', function (): void {
    [$therapist, [$location]] = acceptSetUp(['intake_enabled' => true]);
    $request = pendingWithIntake($therapist, $location);

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->assertSee('View intake')
        ->assertDontSee('Penicillin')
        ->call('toggleExpanded', $request->id)
        ->assertSee('Hide intake')
        ->assertSee('Main complaint: Lower back pain after lifting')
        ->assertSee('Allergies: Penicillin')
        ->assertSee('Pain area: Lower Back, Knee Left')
        ->assertSee('Pain level: 6 of 10')
        ->assertDontSee('Since the last visit');
});

it('shows no intake link for a request without intake', function (): void {
    [$therapist, [$location]] = acceptSetUp(['intake_enabled' => true]);
    createRequestVerify($therapist, '71 123 456');
    createRequestSubmit($therapist, $location);

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')->assertDontSee('View intake');
});

it('purges the intake with the name 30 days after a final status', function (): void {
    [$therapist, [$location]] = acceptSetUp(['intake_enabled' => true]);
    $request = pendingWithIntake($therapist, $location);
    $request->update(['status' => 'rejected', 'decided_at' => now()->subDays(31)]);

    app(PurgeBookingRequestDataAction::class)->execute();

    expect($request->refresh()->intake)->toBeNull()->and($request->full_name)->toBeNull();
});

it('stores no intake from a submit when the therapist collects none', function (): void {
    [$therapist, [$location]] = acceptSetUp(['intake_enabled' => false]);
    $request = pendingWithIntake($therapist, $location);

    expect($request->intake)->toBeNull();
});
