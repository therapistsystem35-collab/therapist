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

it('never shows the name of an account that is not this therapist patient, in the sheet or the accept modal', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    [$other] = availabilityScenario();
    createRequestPatient($other, '71 555 111', 'Zed', 'Elsewhere');
    User::factory()->patient()->create(['first_name' => 'Nada', 'last_name' => 'Fares', 'phone' => '+96171123456']);
    $noFile = acceptPending($therapist, $location, '71 123 456', 'Karim Typed');
    $otherOnly = acceptPending($therapist, $location, '71 555 111', 'Dana Person', ['startTime' => '11:00']);

    $sheet = Livewire::test(BookingRequestsSheet::class)->call('openSheet');
    $sheet->assertSee('This number already has a TheraLink account. When you accept, choose how to add this patient.')
        ->assertDontSee('Nada')->assertDontSee('Zed')->assertDontSee('Elsewhere')->assertDontSee('your patient');

    $sheet->call('startAccept', $noFile->id)
        ->assertSee('Add Karim Typed as a patient')
        ->assertSee('This number already has a TheraLink account.')
        ->assertSeeInOrder(['Link to existing', 'Use the account as the patient.'])
        ->assertDontSee('Nada')->assertDontSee('Fares', false)->assertDontSee('Zed');

    $sheet->call('closeDialogs')->call('startAccept', $otherOnly->id)->assertDontSee('Zed')->assertDontSee('Elsewhere');
});

it('shows this therapist own patient name when the number belongs to their patient', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
    acceptPending($therapist, $location, '71 123 456', 'Karim Fares');

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->assertSee('This number belongs to your patient Ahmad Nasser.')
        ->assertDontSee('already has a TheraLink account');
});

it('shows the therapist the file number on a new patient request whose phone has a file, and only this therapist own files', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    [$other] = availabilityScenario();
    $mine = createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
    createRequestPatient($other, '71 555 111', 'Zed', 'Elsewhere');
    acceptPending($therapist, $location, '71 123 456', 'Karim Typed');
    acceptPending($therapist, $location, '71 555 111', 'Dana Typed', ['startTime' => '11:00']);
    acceptPending($therapist, $location, '71 888 222', 'Plain Person', ['startTime' => '12:00']);

    $rows = collect(app(BookingRequestSheetService::class)->rows((int) $therapist->id))->keyBy('name');

    expect($rows['Karim Typed']['ownerFileNo'])->toBe($mine->file_no)
        ->and($rows['Dana Typed']['ownerFileNo'])->toBeNull()
        ->and($rows['Plain Person']['ownerFileNo'])->toBeNull();

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->assertSee('This number already has a file here: '.$mine->file_no)
        ->assertDontSee('Zed')->assertDontSee('Elsewhere');
});

it('escapes the file number in the pending sheet', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    $patient->forceFill(['file_no' => '<script>alert(1)</script>'])->save();
    acceptPending($therapist, $location, '71 123 456', 'Karim Typed');

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
});

it('still lets the therapist accept a request on an account without a file here as Link to existing', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $owner = User::factory()->patient()->create(['first_name' => 'Nada', 'last_name' => 'Fares', 'phone' => '+96171123456']);
    $request = acceptPending($therapist, $location, '71 123 456', 'Karim Fares');

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->call('startAccept', $request->id)
        ->set('acceptChoice', 'link_existing')
        ->call('confirmAccept');

    $patient = Patient::query()->sole();
    expect($patient->user_id)->toBe($owner->id)
        ->and($patient->therapist_id)->toBe($therapist->id)
        ->and($request->refresh()->status->value)->toBe('accepted')
        ->and(AppointmentSchedule::query()->count())->toBe(1);
});

it('leaks the account name through no other booking surface: calendar, notification, email, audit', function (): void {
    Mail::fake();
    [$therapist, [$location]] = acceptSetUp();
    [$other] = availabilityScenario();
    User::factory()->patient()->create(['first_name' => 'Nadaleak', 'last_name' => 'Faresleak', 'phone' => '+96171123456']);
    createRequestPatient($other, '71 555 111', 'Zedleak', 'Elsewhereleak');
    $mine = acceptPending($therapist, $location, '71 123 456', 'Karim Typed');
    acceptPending($therapist, $location, '71 555 111', 'Dana Typed', ['startTime' => '11:00']);

    $events = json_encode(Livewire::test(Appointments::class)->instance()->getCalendarEvents('2026-11-01', '2026-11-08'));
    $notifications = json_encode(Notification::query()->get()->toArray());
    $audit = json_encode(AuditLog::query()->get()->toArray());
    $sent = collect(Mail::queued(App\Domains\Booking\Mail\BookingRequestMail::class))->map(fn ($m) => $m->patientName.'|'.$m->envelope()->subject)->implode(' ');
    $mailViews = collect(Mail::queued(App\Domains\Booking\Mail\BookingRequestMail::class))->map(fn ($m) => $m->render())->implode(' ');

    foreach (['Nadaleak', 'Faresleak', 'Zedleak', 'Elsewhereleak'] as $secret) {
        foreach (['events' => $events, 'notifications' => $notifications, 'audit' => $audit, 'mail' => $sent.$mailViews, 'row' => json_encode(app(App\Domains\Booking\Services\BookingRequestSheetService::class)->rows((int) $therapist->id))] as $surface => $text) {
            expect([$surface => str_contains((string) $text, $secret)])->toBe([$surface => false]);
        }
    }

    expect($events)->toContain('Karim Typed')
        ->and($mine->phone_owner_user_id)->not->toBeNull()
        ->and(DB::table('audit_logs')->where('entity_type', 'booking_request')->where('new_values', 'like', '%phone_owner%')->count())->toBe(0);
});
