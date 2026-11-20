<?php

declare(strict_types=1);

use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\Actions\ExpireBookingRequestsAction;
use App\Domains\Booking\Actions\RejectBookingRequestAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\RejectBookingRequestData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Events\BookingRequestCreated;
use App\Domains\Booking\Mail\BookingCancelledByPatientMail;
use App\Domains\Booking\Mail\BookingConfirmedMail;
use App\Domains\Booking\Mail\BookingRequestMail;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Services\BookingTokenService;
use App\Domains\Notifications\Models\Notification;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/AcceptTestHelpers.php';
require_once __DIR__.'/Support/OtpTestHelpers.php';
require_once __DIR__.'/Support/AppointmentEditTestHelpers.php';

/*
|--------------------------------------------------------------------------
| Notifications (spec 12, v1.6)
|--------------------------------------------------------------------------
|
| TheraLink sends the patient nothing about a booking. The therapist gets an email when
| notify_email is on and an in-app notice always. A confirmed appointment gets the normal reminder,
| armed by AppointmentService::create() like any manual appointment.
|
*/

/**
 * A therapist with reminders (automation plan), the real send path (whatsapp channel, SIDs set),
 * a recording channel, and mail faked. The reminder jobs are faked so they can be asserted.
 *
 * @return array{0: App\Domains\Users\Models\User, 1: list<App\Domains\Therapists\Models\TherapistLocation>, 2: OtpRecordingChannel}
 */
function notifySetUp(array $settings = [], array $capacities = [1]): array
{
    [$therapist, $locations] = acceptSetUp($settings, $capacities);
    assignTherapistBasicAutomationPlan($therapist);

    config()->set('services.message_channel', 'whatsapp');
    config()->set('services.twilio.whatsapp_appointment_reminder_template', 'HXreminderclinic');
    config()->set('services.twilio.whatsapp_appointment_reminder_private_template', 'HXreminderprivate');

    $channel = new OtpRecordingChannel;
    app()->instance(IMessageChannel::class, $channel);
    Mail::fake();
    Queue::fake([SendAppointmentReminderJob::class, App\Domains\Appointments\Jobs\CloseAppointmentAtEndTimeJob::class]);

    return [$therapist, $locations, $channel];
}

/**
 * Direct confirm of a returning patient by phone and file number. Returns the request.
 */
function notifyDirect(App\Domains\Users\Models\User $therapist, App\Domains\Therapists\Models\TherapistLocation $location, string $phone = '71 123 456', array $overrides = []): BookingRequest
{
    $patient = createRequestPatient($therapist, $phone);
    createRequestPhone($therapist, $phone);
    $result = createRequestSubmit($therapist, $location, array_merge(['patientType' => BookingPatientType::Returning, 'fileNumber' => $patient->file_no, 'fullName' => null], $overrides));
    expect($result->status)->toBe('confirmed');

    return BookingRequest::query()->findOrFail($result->request->id);
}

// ─── New request ───────────────────────────────────────────────────────────

it('sends the patient nothing, and the therapist the email and in-app notice, for a new request', function (): void {
    [$therapist, [$location], $channel] = notifySetUp();
    createRequestPhone($therapist, '71 123 456');

    $result = createRequestSubmit($therapist, $location);

    expect($result->status)->toBe('pending')
        ->and($channel->sent)->toBe([]);
    Mail::assertQueued(BookingRequestMail::class, fn ($mail) => $mail->hasTo($therapist->email) && $mail->patientName === 'Rami Khoury');

    $note = Notification::query()->where('type', 'booking_request')->sole();
    expect($note->to_user_id)->toBe($therapist->id)->and($note->from_user_id)->toBe($therapist->id)
        ->and($note->message)->toContain('Rami Khoury wants to book an appointment on Wed, Nov 4 at 10:00 AM')
        ->and($note->message)->toContain('Contact them to confirm');
});

it('gives the manage link only to the done screen, and it opens with the plain status', function (): void {
    [$therapist, [$location]] = notifySetUp();
    createRequestPhone($therapist, '71 123 456');
    $result = createRequestSubmit($therapist, $location);

    expect(hash('sha256', $result->plainToken))->toBe($result->request->manage_token_hash)
        ->and(app(BookingTokenService::class)->forRequest($result->request->uuid))->toBe($result->plainToken)
        ->and(strlen($result->plainToken))->toBe(48);

    $manage = $this->get('/booking/'.$result->plainToken)->assertOk();
    expect(bookingScreen($manage)['screen'])->toBe('manage')
        ->and(bookingProps($manage)['view']['state'])->toBe('pending');
});

it('sends no therapist email when booking emails are off, keeps the in-app notice, and sends the patient nothing (edge 46)', function (): void {
    [$therapist, [$location], $channel] = notifySetUp();
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['notify_email' => false]);
    createRequestPhone($therapist, '71 123 456');

    createRequestSubmit($therapist, $location);
    notifyDirect($therapist, $location, '71 222 333', ['startTime' => '14:00']);

    Mail::assertNothingQueued();
    expect($channel->sent)->toBe([])
        ->and(Notification::query()->where('type', 'booking_request')->count())->toBe(1)
        ->and(Notification::query()->where('type', 'booking_confirmed')->count())->toBe(1);
});

it('sends nothing for a request that rolled back', function (): void {
    [$therapist, [$location], $channel] = notifySetUp();
    createRequestPhone($therapist, '71 123 456');
    BookingRequest::creating(fn () => throw new RuntimeException('insert failed'));
    Event::fake([BookingRequestCreated::class]);

    expect(fn () => createRequestSubmit($therapist, $location))->toThrow(RuntimeException::class);

    Event::assertNotDispatched(BookingRequestCreated::class);
    expect($channel->sent)->toBe([]);
    Mail::assertNothingQueued();
});

// ─── Direct confirm: the normal reminder, no booking message (spec 12.2) ───

it('confirms a returning patient with no message to the patient, emails the therapist, and arms the normal reminder', function (): void {
    [$therapist, [$location], $channel] = notifySetUp();

    $request = notifyDirect($therapist, $location);
    $appointment = AppointmentSchedule::query()->sole();

    expect($channel->sent)->toBe([])
        ->and($request->status)->toBe(BookingRequestStatus::Accepted)
        ->and($appointment->reminder_job_id)->not->toBeNull()
        ->and($appointment->reminder_sent_at)->toBeNull();
    Queue::assertPushed(SendAppointmentReminderJob::class, fn (SendAppointmentReminderJob $job): bool => $job->appointmentId === $appointment->id);
    Mail::assertQueued(BookingConfirmedMail::class, fn ($mail) => $mail->hasTo($therapist->email) && $mail->returning === true);
    expect(Notification::query()->where('type', 'booking_confirmed')->count())->toBe(1);
});

it('arms the same reminder as a manual appointment at the same time (edges 27 and 28)', function (string $date, string $time): void {
    [$therapist, [$location], $channel] = notifySetUp(['min_notice_hours' => 0], [2]);
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 2)->setTime(9, 55));

    notifyDirect($therapist, $location, '71 123 456', ['date' => $date, 'startTime' => $time]);
    $appointment = AppointmentSchedule::query()->sole();
    $onlineJob = Queue::pushed(SendAppointmentReminderJob::class)->last();

    // No booking message, whatever the window: only the reminder path decides.
    expect($channel->sent)->toBe([])->and($appointment->reminder_job_id)->not->toBeNull();

    // Arming the same appointment the way a manual one is armed gives the same send time.
    app(App\Domains\Appointments\Services\AppointmentReminderService::class)->arm($appointment->refresh(), 'test');
    $manualJob = Queue::pushed(SendAppointmentReminderJob::class)->last();

    expect($onlineJob->appointmentId)->toBe($appointment->id)
        ->and($manualJob->appointmentId)->toBe($appointment->id)
        ->and($onlineJob->delay?->getTimestamp())->toBe($manualJob->delay?->getTimestamp());
})->with([
    'inside the window, starting in five minutes' => ['2026-11-02', '10:00'],
    'outside the window, the next day' => ['2026-11-03', '15:00'],
]);

// ─── Accept, reject, expire, void: nothing to the patient ──────────────────

it('sends the patient nothing on a therapist accept, sends no therapist email, and arms the reminder', function (): void {
    [$therapist, [$location], $channel] = notifySetUp();
    $request = acceptPending($therapist, $location);
    Mail::fake();

    app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id));

    $appointment = AppointmentSchedule::query()->sole();
    expect($channel->sent)->toBe([])
        ->and($appointment->reminder_job_id)->not->toBeNull();
    Queue::assertPushed(SendAppointmentReminderJob::class, fn (SendAppointmentReminderJob $job): bool => $job->appointmentId === $appointment->id);
    Mail::assertNothingQueued();
});

it('sends the patient nothing on a reject, a bulk reject, an expiry or a void', function (): void {
    [$therapist, [$location], $channel] = notifySetUp(['response_window_hours' => 2], [3]);
    $a = acceptPending($therapist, $location, '71 100 001');
    $b = acceptPending($therapist, $location, '71 100 002');
    $c = acceptPending($therapist, $location, '71 100 003');

    app(RejectBookingRequestAction::class)->execute(new RejectBookingRequestData([$a->id], 'other', "Away  this\nweek"));
    app(RejectBookingRequestAction::class)->execute(new RejectBookingRequestData([$b->id], 'time_unavailable'));
    $this->travel(3)->hours();
    app(ExpireBookingRequestsAction::class)->execute();

    $this->travelBack();
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 2)->setTime(10, 0));
    $d = acceptPending($therapist, $location, '71 100 004', 'Other Person', ['date' => '2026-11-06']);
    $therapist->therapistProfile->update(['subscription_ends_at' => now()->subDays(10)]);
    app(ExpireBookingRequestsAction::class)->execute();

    expect($channel->sent)->toBe([])
        ->and($a->refresh()->status)->toBe(BookingRequestStatus::Rejected)
        ->and($a->reject_reason)->toBe('Away this week')
        ->and($c->refresh()->status)->toBe(BookingRequestStatus::Expired)
        ->and($d->refresh()->status)->toBe(BookingRequestStatus::Void);
});

// ─── Patient cancels ───────────────────────────────────────────────────────

it('emails and notifies the therapist when a patient cancels a confirmed appointment, and only notifies for a pending request', function (): void {
    [$therapist, [$location], $channel] = notifySetUp(capacities: [2]);
    $confirmed = notifyDirect($therapist, $location, '71 111 111');
    $token = app(BookingTokenService::class)->forRequest($confirmed->uuid);
    $pending = acceptPending($therapist, $location, '71 222 222');
    $pendingToken = app(BookingTokenService::class)->forRequest($pending->uuid);
    Mail::fake();

    $this->post("/booking/{$token}/cancel/appointment");
    Mail::assertQueued(BookingCancelledByPatientMail::class, fn ($mail) => $mail->hasTo($therapist->email));
    expect(Notification::query()->where('type', 'booking_cancelled')->count())->toBe(1);

    Mail::fake();
    $this->post("/booking/{$pendingToken}/cancel/request");
    Mail::assertNothingQueued();
    expect(Notification::query()->where('type', 'booking_cancelled')->count())->toBe(2)
        ->and($channel->sent)->toBe([]);
});

it('names the appointment as it is now in the cancel notice and email after a reschedule, a new place and a new length (A6)', function (): void {
    [$therapist, [$a, $b]] = notifySetUp(capacities: [1, 1]);
    $a->update(['name' => 'Hamra Clinic']);
    $b->update(['name' => 'Jounieh Clinic']);
    $confirmed = notifyDirect($therapist, $a, '71 111 111');
    $appointment = AppointmentSchedule::query()->findOrFail($confirmed->appointment_schedule_id);
    bookingEditAppointment($therapist, $appointment, ['date' => '2026-11-06', 'time' => '14:30:00', 'duration' => 60, 'therapistLocationId' => $b->id]);
    $token = app(BookingTokenService::class)->forRequest($confirmed->uuid);
    Mail::fake();

    $this->post("/booking/{$token}/cancel/appointment");

    Mail::assertQueued(BookingCancelledByPatientMail::class, fn ($mail) => $mail->dateLabel === 'Fri, Nov 6' && $mail->timeLabel === '2:30 PM'
        && $mail->durationMin === 60 && $mail->locationName === 'Jounieh Clinic');
    $note = Notification::query()->where('type', 'booking_cancelled')->sole();
    expect($note->message)->toContain('on Fri, Nov 6 at 2:30 PM at Jounieh Clinic')->not->toContain('Hamra')->not->toContain('Nov 4');
});

it('names the patient now on the appointment in the cancel notice (A6, A7)', function (): void {
    [$therapist, [$location]] = notifySetUp();
    $confirmed = notifyDirect($therapist, $location, '71 111 111');
    $parent = App\Domains\Patients\Models\Patient::query()->findOrFail($confirmed->patient_id);
    $child = createRequestDependent($therapist, $parent, 'Lina', 'Saab');
    bookingEditAppointment($therapist, AppointmentSchedule::query()->findOrFail($confirmed->appointment_schedule_id), ['patientId' => $child->id]);

    $this->post('/booking/'.app(BookingTokenService::class)->forRequest($confirmed->uuid).'/cancel/appointment');

    expect(Notification::query()->where('type', 'booking_cancelled')->sole()->message)->toContain($child->user->fullName().' cancelled the appointment');
});

it('writes the therapist notice with Levantine Arabic dates when the app speaks Arabic', function (): void {
    [$therapist, [$location]] = notifySetUp();
    config()->set('app.locale', 'ar');
    createRequestPhone($therapist, '71 123 456');

    createRequestSubmit($therapist, $location, ['startTime' => '14:30']);

    $note = Notification::query()->where('type', 'booking_request')->sole();
    expect($note->message)->toContain('4 تشرين الثاني 2026')->toContain('2:30 مساءً')->not->toContain('Nov');
    Mail::assertQueued(BookingRequestMail::class, fn ($mail) => $mail->dateLabel === '4 تشرين الثاني 2026');
});

it('sends no email for a patient cancel when emails are off', function (): void {
    [$therapist, [$location]] = notifySetUp();
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['notify_email' => false]);
    $confirmed = notifyDirect($therapist, $location);
    Mail::fake();

    $this->post('/booking/'.app(BookingTokenService::class)->forRequest($confirmed->uuid).'/cancel/appointment');

    Mail::assertNothingQueued();
    expect(Notification::query()->where('type', 'booking_cancelled')->count())->toBe(1);
});

// ─── Failures never break the booking (edge 30) ────────────────────────────

it('does not break the booking when the mail queue fails (edge 30)', function (): void {
    [$therapist, [$location]] = notifySetUp();
    Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));
    createRequestPhone($therapist, '71 123 456');

    $result = createRequestSubmit($therapist, $location);

    expect($result->status)->toBe('pending')
        ->and(BookingRequest::query()->count())->toBe(1)
        ->and(Notification::query()->where('type', 'booking_request')->count())->toBe(1);
});

// ─── Emails ────────────────────────────────────────────────────────────────

it('renders the therapist emails without a phone, file number or identity data, in English and Arabic', function (): void {
    $english = new BookingRequestMail('Dr Haddad', 'Rami Khoury', 'Wed, Nov 4', '10:00 AM', 60, 'Hamra Clinic', false, 'https://app.example/physio-dashboard/appointments', 'en');
    $arabic = new BookingConfirmedMail('د. حداد', 'أحمد ناصر', 'Wed, Nov 4', '10:00 AM', 45, 'عيادة الحمرا', true, 'https://app.example/physio-dashboard/appointments', 'ar');

    $english->render();
    $arabic->render();

    // The body is the React Email template booking-therapist: its copy, link and dir are checked against
    // the real renderer (tests/Feature/Mail/MailRendererContractTest.php, tests/Fixtures/mail/booking-*.json).
    [$en, $ar] = app(App\Core\Render\Interface\IRenderer::class)->rendered();

    expect($en['template'])->toBe('booking-therapist')
        ->and($en['locale'])->toBe('en')
        ->and($en['props'])->toMatchArray(['kind' => 'request', 'patientName' => 'Rami Khoury', 'dateLabel' => 'Wed, Nov 4', 'timeLabel' => '10:00 AM', 'buttonUrl' => 'https://app.example/physio-dashboard/appointments'])
        ->and(json_encode($en['props']))->not->toMatch('/\+?\d{8,}/')
        ->and(array_keys($en['props']))->not->toContain('phone')->not->toContain('fileNumber')
        ->and($ar['locale'])->toBe('ar')
        ->and($ar['props'])->toMatchArray(['kind' => 'confirmed', 'patientName' => 'أحمد ناصر', 'returning' => true]);
    expect($english->envelope()->subject)->toBe('Rami Khoury wants to book an appointment on Wed, Nov 4 at 10:00 AM')
        ->and($arabic->envelope()->subject)->toContain('أحمد ناصر');
});

it('queues the therapist emails with retries so a final failure lands in failed_jobs', function (): void {
    $mail = new BookingRequestMail('Dr', 'Rami', 'Wed, Nov 4', '10:00 AM', 60, 'Clinic', false, 'https://x.example', 'en');

    expect($mail)->toBeInstanceOf(Illuminate\Contracts\Queue\ShouldQueue::class)
        ->and($mail->tries)->toBe(3)
        ->and($mail->backoff())->toBe([30, 120]);
});

// ─── Dropped patient templates (spec 12.1 item 4) ──────────────────────────

it('has no patient booking templates left in the config, and keeps the OTP one only', function (): void {
    $twilio = config('services.twilio');
    $services = (string) file_get_contents(base_path('config/services.php'));
    $env = (string) file_get_contents(base_path('.env.example'));

    foreach (['request_received', 'accepted', 'rejected'] as $template) {
        foreach (['en', 'ar'] as $locale) {
            expect(array_key_exists("whatsapp_booking_{$template}_template_{$locale}", $twilio))->toBeFalse();
        }
    }

    expect($services)->not->toContain('BOOKING_ACCEPTED_TEMPLATE')->not->toContain('BOOKING_REQUEST_RECEIVED_TEMPLATE')->not->toContain('BOOKING_REJECTED_TEMPLATE')
        ->and($env)->not->toContain('BOOKING_ACCEPTED_TEMPLATE')
        ->and(array_key_exists('whatsapp_booking_otp_template_en', $twilio))->toBeTrue()
        ->and(class_exists('App\\Domains\\Booking\\Services\\BookingPatientMessageService'))->toBeFalse()
        ->and(class_exists('App\\Domains\\Booking\\Jobs\\SendBookingPatientMessageJob'))->toBeFalse()
        ->and(method_exists(App\Domains\Appointments\Services\AppointmentReminderService::class, 'sendNowAndMarkSent'))->toBeFalse()
        ->and(method_exists(App\Domains\Appointments\Services\AppointmentReminderService::class, 'reminderSendTime'))->toBeFalse();
});

it('derives a stable token per request and a different one per request', function (): void {
    $tokens = app(BookingTokenService::class);

    expect($tokens->forRequest('a-uuid'))->toBe($tokens->forRequest('a-uuid'))
        ->and($tokens->forRequest('a-uuid'))->not->toBe($tokens->forRequest('b-uuid'))
        ->and($tokens->forRequest('a-uuid'))->toMatch('/^[A-Za-z0-9_-]{48}$/');
});

// ─── Part C: request cancel wording (C4) ───────────────────────────────────

it('says a patient cancelled their booking request, not the appointment, for a pending request', function (): void {
    [$therapist, [$location]] = notifySetUp();
    $pending = acceptPending($therapist, $location);

    $this->post('/booking/'.app(BookingTokenService::class)->forRequest($pending->uuid).'/cancel/request');

    $note = Notification::query()->where('type', 'booking_cancelled')->sole();
    expect($note->title)->toBe('Rami Khoury cancelled their booking request for Wed, Nov 4 at 10:00 AM')
        ->and($note->message)->toBe('Rami Khoury cancelled their booking request for Wed, Nov 4 at 10:00 AM.')
        ->and($note->message)->not->toContain('the appointment');
});

// ─── Part C: email buttons and Arabic emails (C3) ──────────────────────────

it('links the request email to the pending sheet and the confirmed and cancelled emails to the calendar day', function (): void {
    [$therapist, [$a, $b]] = notifySetUp(capacities: [1, 1]);
    createRequestPhone($therapist, '71 123 456');
    createRequestSubmit($therapist, $a);
    Mail::assertQueued(BookingRequestMail::class, fn ($mail) => $mail->buttonUrl === route('physio.pages.appointments', ['booking_requests' => 1]));

    $confirmed = notifyDirect($therapist, $a, '71 222 333', ['startTime' => '14:00']);
    Mail::assertQueued(BookingConfirmedMail::class, fn ($mail) => $mail->buttonUrl === route('physio.pages.appointments', ['date' => '2026-11-04']));

    bookingEditAppointment($therapist, AppointmentSchedule::query()->findOrFail($confirmed->appointment_schedule_id), ['date' => '2026-11-06', 'time' => '14:30:00', 'therapistLocationId' => $b->id]);
    Mail::fake();
    $this->post('/booking/'.app(BookingTokenService::class)->forRequest($confirmed->uuid).'/cancel/appointment');

    Mail::assertQueued(BookingCancelledByPatientMail::class, fn ($mail) => str_ends_with($mail->buttonUrl, '?date=2026-11-06'));
});

it('writes the Arabic therapist email with Levantine dates and times, in the subject and the body', function (): void {
    [$therapist, [$location]] = notifySetUp();
    config()->set('app.locale', 'ar');

    notifyDirect($therapist, $location, '71 123 456', ['startTime' => '14:30']);

    $mail = null;
    Mail::assertQueued(BookingConfirmedMail::class, function (BookingConfirmedMail $queued) use (&$mail): bool {
        $mail = $queued;

        return true;
    });

    $mail->render();
    $call = collect(app(App\Core\Render\Interface\IRenderer::class)->rendered())->last();
    expect($mail->dateLabel)->toBe('4 تشرين الثاني 2026')
        ->and($mail->timeLabel)->toBe('2:30 مساءً')
        ->and($mail->envelope()->subject)->toContain('4 تشرين الثاني 2026')->toContain('2:30 مساءً')
        ->and($call['locale'])->toBe('ar')
        ->and($call['props'])->toMatchArray(['dateLabel' => '4 تشرين الثاني 2026', 'timeLabel' => '2:30 مساءً'])
        ->and(json_encode($call['props'], JSON_UNESCAPED_UNICODE))->not->toContain('Nov')->not->toContain('PM');
});

// ─── Part C: pending request nudges (C2) ───────────────────────────────────

function nudgeSweep(): void
{
    app()->call([new App\Domains\Booking\Jobs\ExpireBookingRequestsJob, 'handle']);
}

it('tells the therapist once, in-app only, when a request has less than 2 hours left', function (): void {
    [$therapist, [$location]] = notifySetUp(['response_window_hours' => 3]);
    $request = acceptPending($therapist, $location);
    Mail::fake();

    // 10:00 + 3 hours: at 10:30 there are 2.5 hours left, nothing yet.
    $this->travel(30)->minutes();
    nudgeSweep();
    expect(Notification::query()->where('type', 'booking_request_expiring')->count())->toBe(0);

    $this->travel(35)->minutes();
    nudgeSweep();
    nudgeSweep();

    $note = Notification::query()->where('type', 'booking_request_expiring')->sole();
    expect($note->to_user_id)->toBe($therapist->id)
        ->and($note->title)->toBe('A booking request expires soon')
        ->and($note->message)->toBe("Rami Khoury's booking request for Wed, Nov 4 at 10:00 AM expires at 1:00 PM. Accept or reject it before then in Booking requests on your Appointments page.")
        ->and($request->refresh()->nudged_at)->not->toBeNull()
        ->and($request->status)->toBe(BookingRequestStatus::Pending);
    Mail::assertNothingQueued();
});

it('does not nudge an answered request, and not at all when nudges are off', function (): void {
    [$therapist, [$location]] = notifySetUp(['response_window_hours' => 3], [2]);
    $answered = acceptPending($therapist, $location, '71 100 001');
    app(RejectBookingRequestAction::class)->execute(new RejectBookingRequestData([$answered->id], 'time_unavailable'));
    $waiting = acceptPending($therapist, $location, '71 100 002');
    config()->set('booking.expiry_nudge_enabled', false);

    $this->travel(90)->minutes();
    nudgeSweep();

    expect(Notification::query()->where('type', 'booking_request_expiring')->count())->toBe(0)
        ->and($waiting->refresh()->nudged_at)->toBeNull();

    config()->set('booking.expiry_nudge_enabled', true);
    config()->set('booking.expiry_nudge_minutes', 60);
    nudgeSweep();
    expect(Notification::query()->where('type', 'booking_request_expiring')->count())->toBe(0);

    $this->travel(31)->minutes();
    nudgeSweep();
    expect(Notification::query()->where('type', 'booking_request_expiring')->sole()->metadata)->toBe(['booking_request_id' => $waiting->id]);
});

it('tells the therapist in-app when a request expires unanswered, from the sweep or from a late answer', function (): void {
    [$therapist, [$location]] = notifySetUp(['response_window_hours' => 2], [2]);
    $swept = acceptPending($therapist, $location, '71 100 001');
    $late = acceptPending($therapist, $location, '71 100 002', 'Lina Saab');
    Mail::fake();

    $this->travel(3)->hours();
    app(RejectBookingRequestAction::class)->execute(new RejectBookingRequestData([$late->id], 'time_unavailable'));
    app(ExpireBookingRequestsAction::class)->execute();
    app(ExpireBookingRequestsAction::class)->execute();

    $notes = Notification::query()->where('type', 'booking_request_expired')->orderBy('id')->get();
    expect($notes)->toHaveCount(2)
        ->and($notes[0]->message)->toBe("Lina Saab's booking request for Wed, Nov 4 at 10:00 AM expired before it was answered. The patient sees that the clinic could not confirm it.")
        ->and($notes[1]->metadata)->toBe(['booking_request_id' => $swept->id])
        ->and($late->refresh()->status)->toBe(BookingRequestStatus::Expired);
    Mail::assertNothingQueued();
});

it('keeps the expired notice in English when the therapist UI locale is Arabic', function (): void {
    [$therapist, [$location]] = notifySetUp(['response_window_hours' => 2]);
    $request = acceptPending($therapist, $location, '71 100 003', 'Lina Saab');
    Mail::fake();

    $this->travel(3)->hours();
    app()->setLocale('ar');
    app(ExpireBookingRequestsAction::class)->execute();

    $note = Notification::query()->where('type', 'booking_request_expired')->sole();
    expect($note->title)->toBe(trans('booking_mail.expired.subject', [], 'en'))
        ->and($note->title)->not->toBe(trans('booking_mail.expired.subject', [], 'ar'))
        ->and($note->message)->toContain('expired before it was answered')
        ->and($note->message)->toContain('Lina Saab')->not->toContain('تشرين');
});

it('sends no expired notice when that notice is off, and none for an expiry that rolled back', function (): void {
    [$therapist, [$location]] = notifySetUp(['response_window_hours' => 2]);
    $request = acceptPending($therapist, $location);
    $this->travel(3)->hours();

    Illuminate\Support\Facades\DB::beginTransaction();
    app(App\Domains\Booking\Services\BookingRequestExpiry::class)->expireIfDue(BookingRequest::query()->findOrFail($request->id), Carbon\CarbonImmutable::now());
    Illuminate\Support\Facades\DB::rollBack();
    expect(Notification::query()->where('type', 'booking_request_expired')->count())->toBe(0);

    config()->set('booking.notify_expired', false);
    app(ExpireBookingRequestsAction::class)->execute();

    expect($request->refresh()->status)->toBe(BookingRequestStatus::Expired)
        ->and(Notification::query()->where('type', 'booking_request_expired')->count())->toBe(0);
});
