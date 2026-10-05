<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\Models\BookingRequest;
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
 * this therapist is refused, and the pending sheet never names an account that is not this therapist's patient.
 */
function phoneFileSubmitNew(string $slug, string $phone, string $name = 'Someone New'): void
{
    test()->get("/book/{$slug}");
    test()->post("/book/{$slug}/type", ['patient_type' => 'new']);
    test()->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00']);
    publicFlowNewDetails($slug, $name, $phone)->assertRedirect(route('booking.public.review', ['slug' => $slug]));
}

/** A pending request on `$phone` as the public link made it before the refusal existed. */
function phoneFileLegacyPending(User $therapist, App\Domains\Therapists\Models\TherapistLocation $location, string $phone, ?User $owner, string $name = 'Karim Fares'): BookingRequest
{
    $parsed = app(App\Domains\Booking\Services\BookingPhoneService::class)->parse($phone);

    return BookingRequest::factory()->create([
        'therapist_id' => $therapist->id,
        'therapist_location_id' => $location->id,
        'phone_owner_user_id' => $owner?->id,
        'date' => '2026-11-04',
        'start_time' => '10:00:00',
        'full_name' => $name,
        'phone_e164' => $parsed->e164,
        'phone_hash' => $parsed->hash,
        'expires_at' => now()->addHours(24),
    ]);
}

// ─── Part 1: refused at submit ─────────────────────────────────────────────

it('refuses a new patient on the phone of this therapist patient and creates nothing', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');

    $result = createRequestSubmit($therapist, $location);

    expect($result->status)->toBe(R::PHONE_HAS_FILE)
        ->and(BookingRequest::query()->count())->toBe(0)
        ->and(AppointmentSchedule::query()->count())->toBe(0)
        ->and(Patient::query()->count())->toBe(1);
});

it('refuses a new patient on the phone of an active guardian of this therapist dependent, even without a file of their own here', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $guardian = User::factory()->patient()->create(['phone' => '+96171123456']);
    $child = Patient::factory()->create(['user_id' => User::factory()->patient()->create(['phone' => null])->id, 'therapist_id' => $therapist->id]);
    GuardianPatient::factory()->create(['guardian_user_id' => $guardian->id, 'patient_id' => $child->id, 'relationship' => 'mother']);
    createRequestPhone($therapist, '71 123 456');

    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::PHONE_HAS_FILE)
        ->and(BookingRequest::query()->count())->toBe(0);
});

it('still allows a new patient when the phone belongs only to a patient of another therapist', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$other] = availabilityScenario();
    createRequestPatient($other, '71 555 111', 'Zed', 'Elsewhere');
    createRequestPhone($therapist, '71 555 111');

    $result = createRequestSubmit($therapist, $location);

    expect($result->status)->toBe(R::PENDING)->and(BookingRequest::query()->count())->toBe(1);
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
});

it('spends the three per IP per day submit limit and no file match failures when refusing', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');

    $statuses = [];
    foreach (range(1, 4) as $_) {
        $statuses[] = createRequestSubmit($therapist, $location, ['ip' => '198.51.100.7'])->status;
    }

    expect($statuses)->toBe([R::PHONE_HAS_FILE, R::PHONE_HAS_FILE, R::PHONE_HAS_FILE, R::RATE_LIMITED])
        ->and(BookingRateLimits::fileMatchLocked((int) $therapist->id, app(App\Domains\Booking\Services\BookingPhoneService::class)->parse('71 123 456')->hash, BookingRateLimits::ipHash('198.51.100.7')))->toBeFalse();
});

it('gives a blocked phone the blocked answer, not the file answer', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');
    App\Domains\Booking\Models\BookingBlocklistEntry::query()->create([
        'therapist_id' => $therapist->id,
        'phone_hash' => app(App\Domains\Booking\Services\BookingPhoneService::class)->parse('71 123 456')->hash,
    ]);

    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::BLOCKED);
});

it('shows the patient the message, the returning button and the clinic buttons, with no name and no file number', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    $location->update(['phone' => '+96171123456']);
    $patient = createRequestPatient($therapist, '71 777 888', 'Ahmad', 'Nasser');
    phoneFileSubmitNew($slug, '71 777 888');

    $page = $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '']);

    $page->assertOk()
        ->assertSee('This number is already linked to a file at this clinic. Please book as a returning patient with your file number.')
        ->assertSee('Book as returning patient')
        ->assertSee('Booking for a family member who is new to the clinic? Contact the clinic.')
        ->assertSee('href="tel:+96171123456"', false)
        ->assertSee('wa.me', false)
        ->assertDontSee('Ahmad')->assertDontSee('Nasser')->assertDontSee($patient->file_no)
        ->assertSee('max-w-[640px]', false);
    expect(BookingRequest::query()->count())->toBe(0);

    $this->get("/book/{$slug}/review?lang=ar");
    $ar = $this->post("/book/{$slug}/review?lang=ar", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '']);
    $ar->assertSee('هذا الرقم مرتبط بملف في هذه العيادة. يرجى الحجز كمريض عائد باستخدام رقم ملفك.')->assertSee('احجز كمريض عائد');
});

it('book as returning patient keeps the phone, the date and the time and goes to the file number step', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $patient = createRequestPatient($therapist, '71 777 888', 'Ahmad', 'Nasser');
    phoneFileSubmitNew($slug, '71 777 888');
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '']);

    $this->post("/book/{$slug}/details/returning")->assertRedirect(route('booking.public.details', ['slug' => $slug]));

    $this->get("/book/{$slug}/details")->assertOk()->assertSee('file_number', false)->assertSee('71 777 888');

    publicFlowReturningDetails($slug, $patient->file_no, '71 777 888')->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    $this->get("/book/{$slug}/review")->assertOk()->assertSee('Wednesday 4 November 2026')->assertSee('10:00 AM');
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
        ->assertSee('Link to existing: use the account as the patient')
        ->assertDontSee('Nada')->assertDontSee('Fares', false)->assertDontSee('Zed');

    $sheet->call('closeDialogs')->call('startAccept', $otherOnly->id)->assertDontSee('Zed')->assertDontSee('Elsewhere');
});

it('shows this therapist own patient name when the number belongs to their patient', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $patient = createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
    phoneFileLegacyPending($therapist, $location, '71 123 456', User::query()->findOrFail($patient->user_id));

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->assertSee('This number belongs to your patient Ahmad Nasser.')
        ->assertDontSee('already has a TheraLink account');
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
