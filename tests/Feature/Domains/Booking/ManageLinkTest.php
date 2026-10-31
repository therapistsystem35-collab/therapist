<?php

declare(strict_types=1);

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Support\AppointmentReminderClaimToken;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Events\AppointmentCancelledByPatient;
use App\Domains\Booking\Events\BookingRequestCancelledByPatient;
use App\Domains\Booking\Models\BookingRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';
require_once __DIR__.'/Support/AppointmentEditTestHelpers.php';

/**
 * A pending request made through the real action. Returns its plain manage token.
 *
 * @return array{0: string, 1: BookingRequest}
 */
function manageTokenPending(App\Domains\Users\Models\User $therapist, App\Domains\Therapists\Models\TherapistLocation $location, string $phone = '71 123 456'): array
{
    createRequestPhone($therapist, $phone);
    $result = createRequestSubmit($therapist, $location);
    expect($result->status)->toBe(R::PENDING);

    return [$result->plainToken, $result->request];
}

/**
 * A directly confirmed appointment. Returns its plain manage token and the appointment.
 *
 * @return array{0: string, 1: AppointmentSchedule, 2: BookingRequest}
 */
function manageTokenConfirmed(App\Domains\Users\Models\User $therapist, App\Domains\Therapists\Models\TherapistLocation $location, string $phone = '71 123 456'): array
{
    $patient = createRequestPatient($therapist, $phone);
    createRequestPhone($therapist, $phone);
    $result = createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'fileNumber' => $patient->file_no, 'fullName' => null]);
    expect($result->status)->toBe(R::CONFIRMED);

    return [$result->plainToken, AppointmentSchedule::query()->findOrFail($result->appointmentId), $result->request];
}

// ─── Access ────────────────────────────────────────────────────────────────

it('is a 404 while the feature flag is off', function (): void {
    [$therapist, $locations] = createRequestSetUp();
    [$token] = manageTokenPending($therapist, $locations[0]);

    config()->set('booking.enabled', false);

    $this->get("/booking/{$token}")->assertNotFound();
});

it('answers one identical page for an unknown token, a malformed one and a wrong one', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token] = manageTokenPending($therapist, $location);

    // The last character changes to one it is not: tokens are random, and one in 64 already ends in 'x'.
    $wrongToken = substr($token, 0, -1).(str_ends_with($token, 'x') ? 'y' : 'x');
    expect($wrongToken)->not->toBe($token);

    $wrong = $this->get('/booking/'.$wrongToken);
    $unknown = $this->get('/booking/'.str_repeat('a', 48));
    $short = $this->get('/booking/'.str_repeat('b', 25));

    $wrong->assertNotFound()->assertSee('This link is not active');
    $strip = fn (string $html): string => preg_replace('/(nonce|_token|href)="[^"]*"/', '', $html);
    expect($strip($wrong->getContent()))->toBe($strip($unknown->getContent()))->toBe($strip($short->getContent()));
});

it('sends noindex, no referrer and no cache and uses no tracking scripts', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token] = manageTokenPending($therapist, $location);

    $response = $this->get("/booking/{$token}");

    $response->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertHeader('Referrer-Policy', 'no-referrer');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    // Only the app's own scripts (language switch), nothing inline and nothing from a third party.
    preg_match_all('/<script([^>]*)>/', $response->getContent(), $scripts);
    foreach ($scripts[1] as $attributes) {
        expect($attributes)->toMatch('#src="'.preg_quote(url('/'), '#').'/(js|build)/#');
    }
    // The real tracking code, not the bare letters: the page prints the random manage token and a
    // random nonce, and about 1 in 4,900 tokens contains "fbq" or "gtag". A token never holds "(" or ".".
    expect($response->getContent())
        ->not->toContain('gtag(')->not->toContain('googletagmanager.com')
        ->not->toContain('fbq(')->not->toContain('connect.facebook.net');
});

it('limits manage page requests per IP', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token] = manageTokenPending($therapist, $location);

    for ($i = 0; $i < 30; $i++) {
        $this->get("/booking/{$token}")->assertOk();
    }

    $this->get("/booking/{$token}")->assertStatus(429);
});

// ─── Pending ───────────────────────────────────────────────────────────────

it('shows a pending request with its details, the clinic phone and the cancel button', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $location->update(['address' => 'Hamra Street 5', 'maps_url' => 'https://maps.example/x']);
    [$token] = manageTokenPending($therapist, $location);

    $this->get("/booking/{$token}")
        ->assertOk()
        ->assertSee('Waiting for the clinic')
        ->assertSee('Request sent. The clinic will contact you to confirm.')
        ->assertSee($therapist->fullName())
        ->assertSee('Wednesday 4 November 2026')->assertSee('10:00 AM')->assertSee('Beirut time')->assertSee('60 min')
        ->assertSee($location->name)->assertSee('Hamra Street 5')->assertSee('https://maps.example/x', false)
        ->assertSee($location->phone)
        ->assertSee('WhatsApp the clinic')
        ->assertSee('Cancel request')
        ->assertDontSee('Cancel appointment')
        ->assertDontSee('Add to Google Calendar');
});

it('never shows the patient phone or another patient', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [3]);
    [$token] = manageTokenPending($therapist, $location, '71 111 111');
    createRequestPhone($therapist, '71 222 222');
    createRequestSubmit($therapist, $location, ['fullName' => 'Other Person']);

    $this->get("/booking/{$token}")->assertOk()
        ->assertDontSee('Other Person')->assertDontSee('71 111 111')->assertDontSee('+96171111111')->assertDontSee('Rami Khoury');
});

it('asks for a confirm step before cancelling a request, then releases the hold', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $request] = manageTokenPending($therapist, $location);
    Event::fake([BookingRequestCancelledByPatient::class]);

    $this->get("/booking/{$token}/cancel/request")->assertOk()->assertSee('Cancel this request?')->assertSee('Yes, cancel')->assertSee('No, keep it');
    expect($request->refresh()->status)->toBe(BookingRequestStatus::Pending);

    $this->post("/booking/{$token}/cancel/request")->assertRedirect("/booking/{$token}");

    expect($request->refresh()->status)->toBe(BookingRequestStatus::CancelledByPatient);

    $this->get("/booking/{$token}")->assertSee('You cancelled this request')->assertSee('Your request is cancelled.')->assertDontSee('Cancel request');

    $log = AuditLog::query()->where('action', 'booking_request.cancelled_by_patient')->sole();
    expect($log->actor_type)->toBe(AuditActorType::Patient)->and($log->user_id)->toBeNull();

    // The place is free again.
    createRequestPhone($therapist, '71 222 333');
    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::PENDING);
});

it('cancels a request idempotently', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token] = manageTokenPending($therapist, $location);

    $this->post("/booking/{$token}/cancel/request");
    $this->post("/booking/{$token}/cancel/request")->assertRedirect("/booking/{$token}");

    expect(AuditLog::query()->where('action', 'booking_request.cancelled_by_patient')->count())->toBe(1);
    $this->get("/booking/{$token}")->assertSee('Your request is cancelled.');
});

it('does not cancel a request that was accepted meanwhile', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $request] = manageTokenPending($therapist, $location);
    $this->actingAs($therapist);
    app(App\Domains\Booking\Actions\AcceptBookingRequestAction::class)->execute(new App\Domains\Booking\DTO\AcceptBookingRequestData($request->id));
    auth()->logout();

    $this->post("/booking/{$token}/cancel/request")->assertRedirect("/booking/{$token}");

    expect($request->refresh()->status)->toBe(BookingRequestStatus::Accepted)
        ->and(AppointmentSchedule::query()->sole()->status)->toBe(AppointmentStatus::Scheduled);
    $this->get("/booking/{$token}")->assertSee('This can no longer be cancelled here.');
});

it('cannot cancel with another request token or without the right kind', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [3]);
    [$tokenA, $a] = manageTokenPending($therapist, $location, '71 111 111');
    [$tokenB, $b] = manageTokenPending($therapist, $location, '71 222 222');

    $this->post("/booking/{$tokenA}/cancel/request");

    expect($a->refresh()->status)->toBe(BookingRequestStatus::CancelledByPatient)
        ->and($b->refresh()->status)->toBe(BookingRequestStatus::Pending);

    // A pending request has no appointment to cancel.
    $this->post("/booking/{$tokenB}/cancel/appointment")->assertRedirect("/booking/{$tokenB}");
    expect($b->refresh()->status)->toBe(BookingRequestStatus::Pending);
    $this->get("/booking/{$tokenB}/cancel/appointment")->assertRedirect("/booking/{$tokenB}");
});

// ─── Confirmed ─────────────────────────────────────────────────────────────

it('shows a confirmed appointment with the cancel button outside the cutoff', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token] = manageTokenConfirmed($therapist, $location);

    $this->get("/booking/{$token}")->assertOk()->assertSee('Confirmed')->assertSee('Cancel appointment')->assertDontSee('Cancel request');
});

it('offers Add to calendar for a confirmed appointment: a Google link and an .ics file (Part 4)', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $appointment] = manageTokenConfirmed($therapist, $location);

    $this->get("/booking/{$token}")->assertSee('Add to Google Calendar')->assertSee('Add to calendar (.ics)');

    $google = $this->get("/booking/{$token}/calendar/google");
    $google->assertRedirect();
    expect($google->headers->get('Location'))->toStartWith('https://calendar.google.com/calendar/render?action=TEMPLATE')
        ->toContain('dates=20261104T080000Z%2F20261104T084500Z');

    $ics = $this->get("/booking/{$token}/calendar/ics");
    $ics->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
    expect($ics->getContent())->toContain("BEGIN:VCALENDAR\r\n")
        ->toContain('DTSTART:20261104T080000Z')->toContain('DTEND:20261104T084500Z')
        ->toContain('SUMMARY:Appointment with Dr. '.$therapist->fullName())
        ->toContain('LOCATION:'.$location->name)
        ->not->toContain('+961');
});

it('offers no calendar file for a request that is not confirmed', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token] = manageTokenPending($therapist, $location);

    $this->get("/booking/{$token}/calendar/ics")->assertRedirect(route('booking.manage.show', ['token' => $token]));
    $this->get('/booking/'.str_repeat('z', 48).'/calendar/ics')->assertNotFound();
});

it('cancels an appointment: status event with actor patient, close job cleared, audit, event after commit', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $appointment, $request] = manageTokenConfirmed($therapist, $location);
    DB::table('appointment_schedules')->where('id', $appointment->id)->update(['close_job_id' => 'job-1']);
    Event::fake([AppointmentCancelledByPatient::class]);

    $this->get("/booking/{$token}/cancel/appointment")->assertOk()->assertSee('Cancel this appointment?');
    $this->post("/booking/{$token}/cancel/appointment")->assertRedirect("/booking/{$token}");

    $appointment->refresh();
    $event = DB::table('appointment_status_events')->where('appointment_schedule_id', $appointment->id)->orderByDesc('id')->first();
    $log = AuditLog::query()->where('action', 'appointment.cancelled_by_patient')->sole();

    expect($appointment->status)->toBe(AppointmentStatus::Cancelled)
        ->and($appointment->close_job_id)->toBeNull()
        ->and($event->to_status)->toBe('cancelled')
        ->and($event->source)->toBe('patient')
        ->and($event->actor_id)->toBeNull()
        ->and($log->actor_type)->toBe(AuditActorType::Patient)
        ->and($log->user_id)->toBeNull()
        ->and($log->entity_id)->toBe($appointment->id)
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Accepted);
    Event::assertDispatched(AppointmentCancelledByPatient::class, fn ($e) => $e->appointmentId === $appointment->id && $e->therapistId === $therapist->id);

    $this->get("/booking/{$token}")->assertSee('You cancelled this appointment')->assertSee('Your appointment is cancelled. The clinic has been told.')
        ->assertDontSee('The clinic cancelled this appointment')->assertDontSee('Cancel appointment');
});

it('cancels an appointment idempotently', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $appointment] = manageTokenConfirmed($therapist, $location);

    $this->post("/booking/{$token}/cancel/appointment");
    $this->post("/booking/{$token}/cancel/appointment")->assertRedirect("/booking/{$token}");

    expect(AuditLog::query()->where('action', 'appointment.cancelled_by_patient')->count())->toBe(1)
        ->and(DB::table('appointment_status_events')->where('appointment_schedule_id', $appointment->id)->where('to_status', 'cancelled')->count())->toBe(1);

    // The second answer says it is already cancelled, and does not claim to tell the clinic again.
    $this->get("/booking/{$token}")->assertSee('This appointment is already cancelled.')->assertDontSee('The clinic has been told.');
});

it('offers no cancel button inside the cutoff and refuses a forged post (edge 23)', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['cancel_cutoff_hours' => 12]);
    [$token, $appointment] = manageTokenConfirmed($therapist, $location);

    // Ten hours before the start.
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 4)->setTime(0, 0));

    $this->get("/booking/{$token}")->assertOk()->assertDontSee('Cancel appointment')
        ->assertSee('starts in less than 12 hours')->assertSee($location->phone);
    $this->get("/booking/{$token}/cancel/appointment")->assertRedirect("/booking/{$token}");

    $this->post("/booking/{$token}/cancel/appointment")->assertRedirect("/booking/{$token}");

    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Scheduled);
    $this->get("/booking/{$token}")->assertSee('This can no longer be cancelled here.');
});

it('allows cancelling right up to the cutoff and not after it', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['cancel_cutoff_hours' => 12]);
    [$token] = manageTokenConfirmed($therapist, $location);

    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 3)->setTime(21, 59));
    $this->get("/booking/{$token}")->assertSee('Cancel appointment');

    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 3)->setTime(22, 0));
    $this->get("/booking/{$token}")->assertDontSee('Cancel appointment');
});

it('shows "This appointment has passed" after the end (edge 24)', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token] = manageTokenConfirmed($therapist, $location);

    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 4)->setTime(12, 0));

    $this->get("/booking/{$token}")->assertOk()->assertSee('This appointment has passed')->assertDontSee('Cancel appointment');
    $this->post("/booking/{$token}/cancel/appointment")->assertRedirect("/booking/{$token}");
    expect(AppointmentSchedule::query()->sole()->status)->not->toBe(AppointmentStatus::Cancelled);
});

it('shows the closed state when the appointment was hard deleted (edge 39)', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $appointment, $request] = manageTokenConfirmed($therapist, $location);
    DB::table('appointment_schedules')->where('id', $appointment->id)->delete();

    $this->get("/booking/{$token}")->assertOk()->assertSee('This booking is no longer active')->assertDontSee('Cancel appointment');
    expect($request->refresh()->status)->toBe(BookingRequestStatus::Accepted)->and($request->appointment_schedule_id)->toBeNull();
});

it('shows "The clinic cancelled this appointment" with no actions when the therapist cancelled it (A8)', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $appointment] = manageTokenConfirmed($therapist, $location);
    app(App\Domains\Appointments\Services\AppointmentService::class)->cancel($appointment->id, $therapist->id);

    $this->get("/booking/{$token}")->assertOk()
        ->assertSee('The clinic cancelled this appointment')
        ->assertDontSee('You cancelled this appointment')
        ->assertSee('Wednesday 4 November 2026')->assertSee($location->phone)
        ->assertDontSee('Cancel appointment')->assertDontSee('Add to Google Calendar')->assertDontSee('Book another time');
    $this->get("/booking/{$token}/cancel/appointment")->assertRedirect("/booking/{$token}");
    $this->get("/booking/{$token}/calendar/ics")->assertRedirect("/booking/{$token}");
});

it('answers a patient cancel after the clinic cancelled with who cancelled, and never "The clinic has been told" (A8)', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $appointment] = manageTokenConfirmed($therapist, $location);
    app(App\Domains\Appointments\Services\AppointmentService::class)->cancel($appointment->id, $therapist->id);
    Event::fake([AppointmentCancelledByPatient::class]);

    // The confirm page was open before the clinic cancelled; the form is posted after.
    $this->post("/booking/{$token}/cancel/appointment")->assertRedirect("/booking/{$token}");

    $this->get("/booking/{$token}")
        ->assertSee('The clinic had already cancelled this appointment, so there was nothing to cancel.')
        ->assertSee('The clinic cancelled this appointment')
        ->assertDontSee('The clinic has been told.');

    Event::assertNotDispatched(AppointmentCancelledByPatient::class);
    expect(AuditLog::query()->where('action', 'appointment.cancelled_by_patient')->count())->toBe(0)
        ->and(DB::table('appointment_status_events')->where('appointment_schedule_id', $appointment->id)->where('source', 'patient')->count())->toBe(0);
});

it('tells the clinic cancel from the patient cancel by the last cancel, and reopens cancel after revertToScheduled (A8)', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $appointment] = manageTokenConfirmed($therapist, $location);
    $service = app(App\Domains\Appointments\Services\AppointmentService::class);

    // The patient cancels, the clinic sets it back to scheduled: the normal confirmed page again.
    $this->post("/booking/{$token}/cancel/appointment");
    $this->get("/booking/{$token}")->assertSee('You cancelled this appointment');

    $service->revertToScheduled($appointment->id, $therapist->id);

    $this->get("/booking/{$token}")->assertSee('Confirmed')->assertSee('Cancel appointment')->assertSee('Add to Google Calendar')
        ->assertDontSee('You cancelled this appointment');

    // Then the clinic cancels: the last cancel is the clinic's.
    $service->cancel($appointment->id, $therapist->id);
    $this->get("/booking/{$token}")->assertSee('The clinic cancelled this appointment')->assertDontSee('Cancel appointment');

    // And back once more: the patient can cancel again, and this time it is theirs.
    $service->revertToScheduled($appointment->id, $therapist->id);
    $this->post("/booking/{$token}/cancel/appointment")->assertRedirect("/booking/{$token}");
    $this->get("/booking/{$token}")->assertSee('You cancelled this appointment')->assertSee('Your appointment is cancelled. The clinic has been told.');
});

it('answers a portal cancel after the clinic cancelled with the clinic cancel, not "Cancelled" (A8)', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [, $appointment, $request] = manageTokenConfirmed($therapist, $location);
    app(App\Domains\Appointments\Services\AppointmentService::class)->cancel($appointment->id, $therapist->id);
    $patientUser = App\Domains\Patients\Models\Patient::query()->findOrFail($appointment->patient_id)->user;

    $result = app(App\Domains\Booking\Actions\CancelAppointmentByPatientAction::class)->executeForPortal($request->id, $patientUser);

    expect($result->wasAlreadyCancelled)->toBeTrue()
        ->and($result->cancelledBy)->toBe(App\Domains\Booking\DTO\ManageCancelResult::BY_CLINIC);
});

// ─── Final states and the 7 day window ─────────────────────────────────────

it('shows a rejected request in plain words without the reason, with Call, WhatsApp and Book another time, then stops 7 days later (edge 54)', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $request] = manageTokenPending($therapist, $location);
    $this->actingAs($therapist);
    app(App\Domains\Booking\Actions\RejectBookingRequestAction::class)->execute(new App\Domains\Booking\DTO\RejectBookingRequestData([$request->id], 'other', 'Away this week'));
    auth()->logout();

    $settings = App\Domains\Booking\Models\BookingSettings::query()->where('therapist_id', $therapist->id)->firstOrFail();

    $this->get("/booking/{$token}")->assertOk()
        ->assertSee("The clinic couldn't confirm this time. Please book another time or contact the clinic.")
        ->assertDontSee('Away this week')
        ->assertSee('href="tel:+961', false)->assertSee('https://wa.me/961', false)
        ->assertSee('Book another time')->assertSee(route('booking.public.landing', ['slug' => $settings->slug]), false)
        ->assertDontSee('Cancel request');

    $this->travel(6)->days();
    $this->get("/booking/{$token}")->assertOk();

    $this->travel(2)->days();
    $this->get("/booking/{$token}")->assertNotFound()->assertSee('This link is not active');
});

it('shows an expired request and a closed one with the same 7 day window', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [2]);
    [$tokenA, $a] = manageTokenPending($therapist, $location, '71 111 111');
    [$tokenB, $b] = manageTokenPending($therapist, $location, '71 222 222');
    $a->update(['status' => 'expired']);
    $b->update(['status' => 'void']);

    $this->get("/booking/{$tokenA}")->assertSee("The clinic couldn't confirm this time. Please book another time or contact the clinic.");
    $this->get("/booking/{$tokenB}")->assertSee("The clinic isn't accepting online bookings right now. Please contact the clinic.");

    $this->travel(8)->days();
    $this->get("/booking/{$tokenA}")->assertNotFound();
    $this->get("/booking/{$tokenB}")->assertNotFound();
});

it('shows a pending request past its hold as expired even before the sweep', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['response_window_hours' => 2]);
    [$token] = manageTokenPending($therapist, $location);

    $this->travel(3)->hours();

    $this->get("/booking/{$token}")->assertSee("The clinic couldn't confirm this time.")->assertDontSee('Cancel request');
});

// ─── Expiry before the sweep (A5) ──────────────────────────────────────────

it('expires a request past its expiry instead of cancelling it when the patient posts cancel before the sweep (A5)', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['response_window_hours' => 2]);
    [$token, $request] = manageTokenPending($therapist, $location);
    Event::fake([BookingRequestCancelledByPatient::class]);

    // The cancel page was open when the hold ran out.
    $this->travel(3)->hours();
    $this->post("/booking/{$token}/cancel/request")->assertRedirect("/booking/{$token}");

    $request->refresh();
    $log = AuditLog::query()->where('action', 'booking_request.expired')->sole();

    expect($request->status)->toBe(BookingRequestStatus::Expired)
        ->and($request->decided_at?->equalTo($request->expires_at))->toBeTrue()
        ->and($log->actor_type)->toBe(AuditActorType::System)
        ->and($log->user_id)->toBeNull()
        ->and(AuditLog::query()->where('action', 'booking_request.cancelled_by_patient')->count())->toBe(0);
    Event::assertNotDispatched(BookingRequestCancelledByPatient::class);

    $this->get("/booking/{$token}")->assertSee("The clinic couldn't confirm this time.")
        ->assertDontSee('Your request is cancelled.')->assertDontSee('This can no longer be cancelled here.');

    // The sweep finds nothing left to do, and a second post changes nothing.
    expect(app(App\Domains\Booking\Actions\ExpireBookingRequestsAction::class)->execute()['expired'])->toBe(0);
    $this->post("/booking/{$token}/cancel/request");
    expect(AuditLog::query()->where('action', 'booking_request.expired')->count())->toBe(1);
});

it('expires a request past its expiry instead of cancelling it from the portal (A5)', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['response_window_hours' => 2]);
    [, $request] = manageTokenPending($therapist, $location);
    $viewer = App\Domains\Users\Models\User::factory()->patient()->create(['phone' => '+96171123456']);

    $this->travel(3)->hours();
    $result = app(App\Domains\Booking\Actions\CancelBookingRequestByPatientAction::class)->executeForPortal($request->id, $viewer);

    expect($result->status)->toBe(App\Domains\Booking\DTO\ManageCancelResult::EXPIRED)
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Expired)
        ->and(AuditLog::query()->where('action', 'booking_request.expired')->count())->toBe(1);
});

it('still cancels a request one minute before its expiry', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['response_window_hours' => 2]);
    [$token, $request] = manageTokenPending($therapist, $location);

    $this->travelTo(CarbonImmutable::instance($request->expires_at)->subMinute());
    $this->post("/booking/{$token}/cancel/request");

    expect($request->refresh()->status)->toBe(BookingRequestStatus::CancelledByPatient)
        ->and($request->decided_at)->not->toBeNull();
});

// ─── Link lifetime (A9, booking.manage_link_days) ──────────────────────────

it('keeps a rejected request link for exactly the configured days after the decision', function (int $days): void {
    config()->set('booking.manage_link_days', $days);
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $request] = manageTokenPending($therapist, $location);
    $this->actingAs($therapist);
    app(App\Domains\Booking\Actions\RejectBookingRequestAction::class)->execute(new App\Domains\Booking\DTO\RejectBookingRequestData([$request->id], 'time_unavailable'));
    auth()->logout();
    $decidedAt = CarbonImmutable::instance($request->refresh()->decided_at);

    $this->travelTo($decidedAt->addDays($days)->subMinute());
    $this->get("/booking/{$token}")->assertOk()->assertSee('Not confirmed');

    $this->travelTo($decidedAt->addDays($days));
    $this->get("/booking/{$token}")->assertNotFound()->assertSee('This link is not active');
})->with([7, 2]);

it('keeps a pending request link while it waits, and an expired one for 7 days after it ran out, swept or not', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['response_window_hours' => 24]);
    [$tokenSwept, $swept] = manageTokenPending($therapist, $location, '71 111 111');
    [$tokenWaiting, $waiting] = manageTokenPending($therapist, $location, '71 222 222');
    $ranOut = CarbonImmutable::instance($swept->expires_at);

    // Waiting: no end while it waits.
    $this->travelTo($ranOut->subMinute());
    $this->get("/booking/{$tokenSwept}")->assertOk()->assertSee('Waiting for the clinic');

    // Only the first is swept: the sweep writes decided_at as the moment it ran out.
    $this->travelTo($ranOut->addMinutes(3));
    app(App\Domains\Booking\Actions\ExpireBookingRequestsAction::class)->execute(CarbonImmutable::now());
    expect($swept->refresh()->status)->toBe(BookingRequestStatus::Expired)
        ->and(CarbonImmutable::instance($swept->decided_at)->equalTo($ranOut))->toBeTrue();
    // The second one was set back to pending, as if the sweep never reached it.
    BookingRequest::query()->whereKey($waiting->id)->update(['status' => 'pending', 'decided_at' => null]);

    $this->travelTo($ranOut->addDays(7)->subMinute());
    $this->get("/booking/{$tokenSwept}")->assertOk()->assertSee("The clinic couldn't confirm this time.");
    $this->get("/booking/{$tokenWaiting}")->assertOk()->assertSee("The clinic couldn't confirm this time.");

    $this->travelTo($ranOut->addDays(7));
    $this->get("/booking/{$tokenSwept}")->assertNotFound();
    $this->get("/booking/{$tokenWaiting}")->assertNotFound();
});

it('counts a cancelled request from the cancel', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $request] = manageTokenPending($therapist, $location);
    $this->post("/booking/{$token}/cancel/request");
    $cancelledAt = CarbonImmutable::instance($request->refresh()->decided_at);

    $this->travelTo($cancelledAt->addDays(7)->subMinute());
    $this->get("/booking/{$token}")->assertOk()->assertSee('You cancelled this request');

    $this->travelTo($cancelledAt->addDays(7));
    $this->get("/booking/{$token}")->assertNotFound();
});

it('keeps an appointment link until 7 days after the appointment ends, then shows the gone page', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $appointment] = manageTokenConfirmed($therapist, $location);

    // 4 Nov 10:00 Beirut, 45 minutes: it ends at 10:45. Edits to the row do not move the end of the link.
    $end = CarbonImmutable::parse('2026-11-04 10:45', 'Asia/Beirut');
    DB::table('appointment_schedules')->where('id', $appointment->id)->update(['updated_at' => now()->addDays(30)]);

    $this->travelTo($end->addDays(7)->subMinute());
    $this->get("/booking/{$token}")->assertOk()->assertSee('This appointment has passed');

    $this->travelTo($end->addDays(7));
    $this->get("/booking/{$token}")->assertNotFound()->assertSee('This link is not active');
});

it('moves the end of an appointment link with a reschedule', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $appointment] = manageTokenConfirmed($therapist, $location);
    bookingEditAppointment($therapist, $appointment, ['date' => '2026-11-20', 'time' => '09:00:00']);

    $this->travelTo(CarbonImmutable::parse('2026-11-04 10:45', 'Asia/Beirut')->addDays(8));
    $this->get("/booking/{$token}")->assertOk()->assertSee('Confirmed');

    $this->travelTo(CarbonImmutable::parse('2026-11-20 09:45', 'Asia/Beirut')->addDays(7));
    $this->get("/booking/{$token}")->assertNotFound();
});

it('keeps a cancelled appointment link 7 days after the end when the cancel came first', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $appointment] = manageTokenConfirmed($therapist, $location);
    app(App\Domains\Appointments\Services\AppointmentService::class)->cancel($appointment->id, $therapist->id);
    $end = CarbonImmutable::parse('2026-11-04 10:45', 'Asia/Beirut');

    // More than 7 days after the cancel, but less than 7 after the end it was booked for: still readable.
    $this->travelTo($end->addDays(7)->subMinute());
    $this->get("/booking/{$token}")->assertOk()->assertSee('The clinic cancelled this appointment');

    $this->travelTo($end->addDays(7));
    $this->get("/booking/{$token}")->assertNotFound();
});

it('keeps a cancelled appointment link 7 days after the cancel when the cancel came after the end', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $appointment] = manageTokenConfirmed($therapist, $location);

    // Two days after it ended, still scheduled (the auto close never ran), the clinic cancels it.
    $this->travelTo(CarbonImmutable::parse('2026-11-06 10:00', 'Asia/Beirut'));
    DB::table('appointment_schedules')->where('id', $appointment->id)->update(['status' => 'scheduled']);
    app(App\Domains\Appointments\Services\AppointmentService::class)->cancel($appointment->id, $therapist->id);
    $cancelledAt = CarbonImmutable::now();

    $this->travelTo($cancelledAt->addDays(7)->subMinute());
    $this->get("/booking/{$token}")->assertOk()->assertSee('The clinic cancelled this appointment');

    $this->travelTo($cancelledAt->addDays(7));
    $this->get("/booking/{$token}")->assertNotFound();
});

it('renders in Arabic right to left', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token] = manageTokenPending($therapist, $location);

    $this->get("/booking/{$token}?lang=ar")->assertSee('dir="rtl"', false)->assertSee('بانتظار رد العيادة')->assertSee('إلغاء الطلب');
});

it('opens from the done screen link', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);
    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''])->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    $done = $this->get("/book/{$slug}/done")->getContent();
    preg_match('#'.preg_quote(url('/booking'), '#').'/([A-Za-z0-9_-]{48})#', $done, $m);

    $this->get('/booking/'.$m[1])->assertOk()->assertSee('Waiting for the clinic');
});

// ─── Reminder claim (edge 38, spec 13.8) ───────────────────────────────────

it('keeps an in-flight reminder claim when the patient or the therapist cancels (edge 38)', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [2]);
    [$token, $appointment] = manageTokenConfirmed($therapist, $location, '71 111 111');
    [$token2, $appointment2] = manageTokenConfirmed($therapist, $location, '71 222 222');
    $claim = AppointmentReminderClaimToken::PREFIX.'abc123';
    DB::table('appointment_schedules')->whereIn('id', [$appointment->id, $appointment2->id])->update(['reminder_job_id' => $claim]);

    $this->post("/booking/{$token}/cancel/appointment");
    app(App\Domains\Appointments\Services\AppointmentService::class)->cancel($appointment2->id, $therapist->id);

    expect(DB::table('appointment_schedules')->where('id', $appointment->id)->value('reminder_job_id'))->toBe($claim)
        ->and(DB::table('appointment_schedules')->where('id', $appointment2->id)->value('reminder_job_id'))->toBe($claim);
});

it('still clears an unclaimed reminder job on cancel', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $appointment] = manageTokenConfirmed($therapist, $location);
    DB::table('appointment_schedules')->where('id', $appointment->id)->update(['reminder_job_id' => 'plain-job-id']);

    $this->post("/booking/{$token}/cancel/appointment");

    expect(DB::table('appointment_schedules')->where('id', $appointment->id)->value('reminder_job_id'))->toBeNull();
});

// ─── C8: each state, with its own actions only ─────────────────────────────

/**
 * The actions the manage page offers, by name, sorted. "contact" is the Call and WhatsApp pair, "keep-link"
 * Copy and Share; the rest are the page's data-action names.
 *
 * @return list<string>
 */
function manageActions(string $html): array
{
    preg_match_all('/data-action="([a-z-]+)"/', $html, $m);
    $actions = array_values(array_unique($m[1]));

    if (str_contains($html, 'data-keep-link')) {
        $actions[] = 'keep-link';
    }

    if (str_contains($html, 'data-clinic-buttons')) {
        $actions[] = 'contact';
    }

    sort($actions);

    return $actions;
}

it('offers each state its own actions only', function (string $state, Closure $make, array $actions, string $status): void {
    [$therapist, [$location]] = createRequestSetUp(['cancel_cutoff_hours' => 12]);
    $token = $make($therapist, $location);

    $html = $this->get("/booking/{$token}")->assertOk()->getContent();

    expect($html)->toContain('data-state="'.$state.'"')->toContain($status)
        ->and(manageActions($html))->toBe($actions);
})->with([
    'pending' => ['pending', fn ($t, $l) => manageTokenPending($t, $l)[0], ['cancel-request', 'contact', 'keep-link'], 'Waiting for the clinic'],
    'confirmed' => ['confirmed', fn ($t, $l) => manageTokenConfirmed($t, $l)[0], ['add-to-calendar', 'cancel-appointment', 'contact', 'keep-link'], 'Your appointment is booked.'],
    'confirmed inside the cutoff' => ['confirmed', function ($t, $l) {
        $token = manageTokenConfirmed($t, $l)[0];
        test()->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 3)->setTime(22, 0));

        return $token;
    }, ['add-to-calendar', 'contact', 'inside-cutoff', 'keep-link'], 'can no longer be cancelled here'],
    'request cancelled by the patient' => ['cancelled_by_patient', function ($t, $l) {
        $token = manageTokenPending($t, $l)[0];
        test()->post("/booking/{$token}/cancel/request");

        return $token;
    }, ['book-again', 'contact'], 'You cancelled this request'],
    'appointment cancelled by the patient' => ['appointment_cancelled', function ($t, $l) {
        $token = manageTokenConfirmed($t, $l)[0];
        test()->post("/booking/{$token}/cancel/appointment");

        return $token;
    }, ['book-again', 'contact'], 'You cancelled this appointment'],
    'cancelled by the clinic' => ['clinic_cancelled', function ($t, $l) {
        [$token, $appointment] = manageTokenConfirmed($t, $l);
        app(App\Domains\Appointments\Services\AppointmentService::class)->cancel($appointment->id, $t->id);

        return $token;
    }, ['contact'], 'The clinic cancelled this appointment'],
    'expired' => ['expired', function ($t, $l) {
        [$token, $request] = manageTokenPending($t, $l);
        $request->update(['status' => 'expired']);

        return $token;
    }, ['book-again', 'contact'], 'Not confirmed'],
    'rejected' => ['rejected', function ($t, $l) {
        [$token, $request] = manageTokenPending($t, $l);
        $request->update(['status' => 'rejected', 'decided_at' => now()]);

        return $token;
    }, ['book-again', 'contact'], 'Not confirmed'],
    'voided' => ['voided', function ($t, $l) {
        [$token, $request] = manageTokenPending($t, $l);
        $request->update(['status' => 'void']);

        return $token;
    }, ['contact'], 'Not confirmed'],
    'completed' => ['completed', function ($t, $l) {
        [$token, $appointment] = manageTokenConfirmed($t, $l);
        DB::table('appointment_schedules')->where('id', $appointment->id)->update(['status' => AppointmentStatus::Completed->value]);

        return $token;
    }, ['book-again', 'contact'], 'This appointment is completed'],
    'past' => ['passed', function ($t, $l) {
        $token = manageTokenConfirmed($t, $l)[0];
        test()->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 4)->setTime(12, 0));

        return $token;
    }, ['book-again', 'contact'], 'This appointment has passed'],
    'missed' => ['passed', function ($t, $l) {
        [$token, $appointment] = manageTokenConfirmed($t, $l);
        DB::table('appointment_schedules')->where('id', $appointment->id)->update(['status' => AppointmentStatus::Missed->value]);

        return $token;
    }, ['book-again', 'contact'], 'This appointment has passed'],
    'reassigned to another patient' => ['reassigned', function ($t, $l) {
        [$token, $appointment] = manageTokenConfirmed($t, $l);
        $other = createRequestPatient($t, '71 999 888', 'Other', 'Person');
        DB::table('appointment_schedules')->where('id', $appointment->id)->update(['patient_id' => $other->id]);

        return $token;
    }, ['contact'], 'The clinic has changed this booking.'],
    'appointment deleted' => ['closed', function ($t, $l) {
        [$token, $appointment] = manageTokenConfirmed($t, $l);
        DB::table('appointment_schedules')->where('id', $appointment->id)->delete();

        return $token;
    }, ['contact'], 'This booking is no longer active'],
]);

it('tells a completed appointment from a passed one and offers no calendar or cancel for either', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $appointment] = manageTokenConfirmed($therapist, $location);
    DB::table('appointment_schedules')->where('id', $appointment->id)->update(['status' => AppointmentStatus::Completed->value]);

    $this->get("/booking/{$token}")->assertOk()
        ->assertSee('This appointment is completed')->assertDontSee('This appointment has passed')
        // The visit's day stays readable; nothing to add to a calendar or cancel.
        ->assertSee('Wednesday 4 November 2026')
        ->assertDontSee('Add to Google Calendar')->assertDontSee('Cancel appointment');

    $this->get("/booking/{$token}/calendar/ics")->assertRedirect("/booking/{$token}");
    $this->get("/booking/{$token}/cancel/appointment")->assertRedirect("/booking/{$token}");
});

it('shows a reassigned booking without its day, time or patient', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $appointment] = manageTokenConfirmed($therapist, $location);
    $other = createRequestPatient($therapist, '71 999 888', 'Other', 'Person');
    DB::table('appointment_schedules')->where('id', $appointment->id)->update(['patient_id' => $other->id]);

    $this->get("/booking/{$token}")->assertOk()
        ->assertDontSee('Wednesday 4 November 2026')->assertDontSee('10:00 AM')->assertDontSee('Other Person')
        ->assertDontSee('data-copy=', false);
});
