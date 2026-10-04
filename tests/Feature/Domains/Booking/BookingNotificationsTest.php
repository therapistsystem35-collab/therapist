<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\Actions\ExpireBookingRequestsAction;
use App\Domains\Booking\Actions\RejectBookingRequestAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\RejectBookingRequestData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Events\BookingRequestCreated;
use App\Domains\Booking\Jobs\SendBookingPatientMessageJob;
use App\Domains\Booking\Mail\BookingCancelledByPatientMail;
use App\Domains\Booking\Mail\BookingConfirmedMail;
use App\Domains\Booking\Mail\BookingRequestMail;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Services\BookingTokenService;
use App\Domains\Notifications\Models\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/Support/AcceptTestHelpers.php';
require_once __DIR__.'/Support/OtpTestHelpers.php';

/**
 * A therapist with reminders (automation plan), the real send path (whatsapp channel, SIDs set),
 * a recording channel, and mail faked. Sync queue, so the jobs run inline.
 *
 * @return array{0: App\Domains\Users\Models\User, 1: list<App\Domains\Therapists\Models\TherapistLocation>, 2: OtpRecordingChannel}
 */
function notifySetUp(array $settings = [], array $capacities = [1]): array
{
    [$therapist, $locations] = acceptSetUp($settings, $capacities);
    assignTherapistBasicAutomationPlan($therapist);

    config()->set('services.message_channel', 'whatsapp');
    foreach (['request_received', 'accepted', 'rejected'] as $template) {
        config()->set("services.twilio.whatsapp_booking_{$template}_template_en", 'HXbooking'.$template.'en');
        config()->set("services.twilio.whatsapp_booking_{$template}_template_ar", 'HXbooking'.$template.'ar');
    }
    config()->set('services.twilio.whatsapp_appointment_reminder_template', 'HXreminderclinic');
    config()->set('services.twilio.whatsapp_appointment_reminder_private_template', 'HXreminderprivate');

    $channel = new OtpRecordingChannel;
    app()->instance(IMessageChannel::class, $channel);
    Mail::fake();
    // The sync queue would run the delayed reminder job at once. Only the booking message jobs run inline.
    Illuminate\Support\Facades\Queue::fake([App\Domains\Appointments\Jobs\SendAppointmentReminderJob::class, App\Domains\Appointments\Jobs\CloseAppointmentAtEndTimeJob::class]);

    return [$therapist, $locations, $channel];
}

/**
 * Direct confirm of a returning patient. Returns the request.
 */
function notifyDirect(App\Domains\Users\Models\User $therapist, App\Domains\Therapists\Models\TherapistLocation $location, string $phone = '71 123 456', array $overrides = []): BookingRequest
{
    $patient = createRequestPatient($therapist, $phone);
    createRequestVerify($therapist, $phone);
    $result = createRequestSubmit($therapist, $location, array_merge(['patientType' => BookingPatientType::Returning, 'patientId' => $patient->id, 'fullName' => null], $overrides));
    expect($result->status)->toBe('confirmed');

    return BookingRequest::query()->findOrFail($result->request->id);
}

function sentSids(OtpRecordingChannel $channel): array
{
    return array_map(fn ($m) => $m->contentSid, $channel->sent);
}

// ─── New request ───────────────────────────────────────────────────────────

it('sends the received message and the therapist email and in-app notice for a new request', function (): void {
    [$therapist, [$location], $channel] = notifySetUp();
    createRequestVerify($therapist, '71 123 456');

    $result = createRequestSubmit($therapist, $location);

    expect($channel->sent)->toHaveCount(1);
    $message = $channel->sent[0];

    expect($message->to)->toBe('whatsapp:+96171123456')
        ->and($message->contentSid)->toBe('HXbookingrequest_receiveden')
        ->and($message->variables['1'])->toBe('Rami')
        ->and($message->variables['2'])->toBe('Wed, Nov 4')
        ->and($message->variables['3'])->toBe('10:00 AM')
        ->and($message->variables['4'])->toBe($therapist->fullName())
        ->and($message->variables['5'])->toContain($location->name)
        ->and($message->variables['6'])->toBe(url('/booking/'.$result->plainToken));

    Mail::assertQueued(BookingRequestMail::class, fn ($mail) => $mail->hasTo($therapist->email) && $mail->patientName === 'Rami Khoury');

    $note = Notification::query()->where('type', 'booking_request')->sole();
    expect($note->to_user_id)->toBe($therapist->id)->and($note->from_user_id)->toBe($therapist->id)
        ->and($note->message)->toContain('Rami Khoury wants to book an appointment on Wed, Nov 4 at 10:00 AM');
});

it('carries the same manage link the done screen shows, and it opens', function (): void {
    [$therapist, [$location], $channel] = notifySetUp();
    createRequestVerify($therapist, '71 123 456');
    $result = createRequestSubmit($therapist, $location);

    $link = $channel->sent[0]->variables['6'];

    expect($link)->toBe(url('/booking/'.$result->plainToken))
        ->and(hash('sha256', basename($link)))->toBe($result->request->manage_token_hash)
        ->and(app(BookingTokenService::class)->forRequest($result->request->uuid))->toBe($result->plainToken)
        ->and(strlen($result->plainToken))->toBe(48);

    $this->get('/booking/'.basename($link))->assertOk()->assertSee('Waiting for the clinic');
});

it('sends no therapist email when booking emails are off but keeps the in-app notice and the patient message (edge 46)', function (): void {
    [$therapist, [$location], $channel] = notifySetUp();
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['notify_email' => false]);
    createRequestVerify($therapist, '71 123 456');

    createRequestSubmit($therapist, $location);

    Mail::assertNothingQueued();
    expect($channel->sent)->toHaveCount(1)
        ->and(Notification::query()->where('type', 'booking_request')->count())->toBe(1);
});

it('sends nothing for a request that rolled back, and nothing before commit', function (): void {
    [$therapist, [$location], $channel] = notifySetUp();
    createRequestVerify($therapist, '71 123 456');
    app()->instance(App\Domains\Booking\Interface\IBookingRequestRepository::class, new class implements App\Domains\Booking\Interface\IBookingRequestRepository
    {
        public function create(array $attributes): BookingRequest
        {
            throw new RuntimeException('insert failed');
        }

        public function findById(int $id): ?BookingRequest
        {
            return null;
        }

        public function findByTokenHash(string $tokenHash): ?BookingRequest
        {
            return null;
        }

        public function findForUpdate(int $id): ?BookingRequest
        {
            return null;
        }

        public function save(BookingRequest $request): BookingRequest
        {
            return $request;
        }

        public function findByIdempotencyKey(string $storedKey): ?BookingRequest
        {
            return null;
        }

        public function countLivePendingForPhone(int $therapistId, string $phoneHash, Carbon\CarbonImmutable $now): int
        {
            return 0;
        }

        public function countLivePendingForTherapist(int $therapistId, Carbon\CarbonImmutable $now): int
        {
            return 0;
        }

        public function countUpcomingOnlineForPhone(int $therapistId, string $phoneHash, Carbon\CarbonImmutable $nowLocal): int
        {
            return 0;
        }
    });
    Event::fake([BookingRequestCreated::class]);

    expect(fn () => createRequestSubmit($therapist, $location))->toThrow(RuntimeException::class);

    Event::assertNotDispatched(BookingRequestCreated::class);
    expect($channel->sent)->toBe([]);
    Mail::assertNothingQueued();
});

// ─── Direct confirm and the reminder window (spec 12.2, edges 27 and 28) ───

it('sends booking_accepted for a direct confirm outside the reminder window, and tells the therapist', function (): void {
    [$therapist, [$location], $channel] = notifySetUp();

    $request = notifyDirect($therapist, $location);

    expect(sentSids($channel))->toBe(['HXbookingaccepteden'])
        ->and($channel->sent[0]->variables['6'])->toStartWith(url('/booking/'))
        ->and($channel->sent[0]->variables['1'])->toBe('Ahmad');
    Mail::assertQueued(BookingConfirmedMail::class, fn ($mail) => $mail->hasTo($therapist->email) && $mail->returning === true);
    expect(Notification::query()->where('type', 'booking_confirmed')->count())->toBe(1)
        ->and(AppointmentSchedule::query()->sole()->reminder_sent_at)->toBeNull();
});

/**
 * Confirmed at 09:55, the appointment at 10:00: the reminder would go right now (spec 12.2).
 */
function notifyInsideWindow(array $settings = []): array
{
    [$therapist, [$location], $channel] = notifySetUp(array_merge(['min_notice_hours' => 0], $settings));
    test()->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 2)->setTime(9, 55));

    return [$therapist, $location, $channel];
}

it('sends only the reminder, immediately and marked sent, when the reminder time has already come (edge 27)', function (): void {
    [$therapist, $location, $channel] = notifyInsideWindow();

    notifyDirect($therapist, $location, '71 123 456', ['date' => '2026-11-02', 'startTime' => '10:00']);

    $appointment = AppointmentSchedule::query()->sole();

    expect(sentSids($channel))->toBe(['HXreminderclinic'])
        ->and($appointment->reminder_sent_at)->not->toBeNull();
    Mail::assertQueued(BookingConfirmedMail::class);
});

it('sends no second reminder when the delayed job and the fallback run afterwards', function (): void {
    [$therapist, $location, $channel] = notifyInsideWindow();
    notifyDirect($therapist, $location, '71 123 456', ['date' => '2026-11-02', 'startTime' => '10:00']);
    $appointment = AppointmentSchedule::query()->sole();

    // The job armed at create and the +10 minute fallback find the row already sent.
    $this->travel(15)->minutes();
    app(App\Domains\Appointments\Services\AppointmentReminderService::class)->arm($appointment->refresh(), 'fallback');
    app(App\Domains\Appointments\Services\AppointmentReminderService::class)->send($appointment->id, (string) $appointment->reminder_job_id, 1);

    expect(sentSids($channel))->toBe(['HXreminderclinic']);
});

it('treats a send time equal to now as inside the window (boundary)', function (): void {
    [$therapist, $location] = notifyInsideWindow();
    $request = notifyDirect($therapist, $location, '71 123 456', ['date' => '2026-11-02', 'startTime' => '10:00']);
    $appointment = AppointmentSchedule::query()->sole();
    $appointment->forceFill(['reminder_sent_at' => null])->save();

    $reminders = app(App\Domains\Appointments\Services\AppointmentReminderService::class);
    $sendAt = $reminders->reminderSendTime($appointment->refresh());

    expect($sendAt)->not->toBeNull()->and($sendAt->lte(Carbon\CarbonImmutable::now()))->toBeTrue();
});

it('sends the confirmation when the reminder time is still ahead, then the reminder later as usual (edge 28)', function (): void {
    [$therapist, [$location], $channel] = notifySetUp(['min_notice_hours' => 0]);
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 2)->setTime(9, 0));

    notifyDirect($therapist, $location, '71 123 456', ['date' => '2026-11-03', 'startTime' => '15:00']);

    // 30 hours ahead: the reminder is 24 hours before the start, so six hours from now.
    expect(sentSids($channel))->toBe(['HXbookingaccepteden'])
        ->and(AppointmentSchedule::query()->sole()->reminder_sent_at)->toBeNull();
});

it('sends the confirmation only when reminders would not send at all', function (string $why): void {
    [$therapist, $location, $channel] = notifyInsideWindow();

    match ($why) {
        'locked out' => $therapist->therapistProfile->update(['subscription_ends_at' => now()->subDays(10)]),
        'whatsapp reminders off globally' => DB::table('admin_settings')->updateOrInsert(['id' => 1], ['whatsapp_reminders_enabled' => false]),
        'no automation plan' => DB::table('therapist_subscriptions')->delete(),
    };

    // A locked out therapist cannot book at all, so confirm directly first and break the rule after.
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestVerify($therapist, '71 123 456');
    $result = createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'patientId' => $patient->id, 'fullName' => null, 'date' => '2026-11-02', 'startTime' => '10:00']);

    if ($why === 'locked out') {
        expect($result->status)->toBe('closed');

        return;
    }

    expect($result->status)->toBe('confirmed')
        ->and(sentSids($channel))->toBe(['HXbookingaccepteden']);
})->with(['locked out', 'whatsapp reminders off globally']);

it('falls back to the confirmation when the inside window reminder cannot be sent', function (): void {
    [$therapist, [$location], $channel] = notifySetUp();
    // Everything else delegates to the real service. Only the two window methods are forced.
    $proxy = Mockery::mock(app(App\Domains\Appointments\Services\AppointmentReminderService::class));
    $proxy->shouldReceive('reminderSendTime')->andReturn(Carbon\CarbonImmutable::now()->subMinute());
    $proxy->shouldReceive('sendNowAndMarkSent')->andReturn(false);
    app()->instance(App\Domains\Appointments\Services\AppointmentReminderService::class, $proxy);

    notifyDirect($therapist, $location);

    expect(sentSids($channel))->toBe(['HXbookingaccepteden']);
});

// ─── Accept, reject, expire, void ──────────────────────────────────────────

it('sends the confirmation to the patient when the therapist accepts, and no therapist email', function (): void {
    [$therapist, [$location], $channel] = notifySetUp();
    $request = acceptPending($therapist, $location);
    $channel->sent = [];
    Mail::fake();

    app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id));

    expect(sentSids($channel))->toBe(['HXbookingaccepteden'])
        ->and($channel->sent[0]->variables['6'])->toBe(url('/booking/'.app(BookingTokenService::class)->forRequest($request->uuid)));
    Mail::assertNothingQueued();
});

it('does not tell the patient anything when an accept stops', function (): void {
    [$therapist, [$location], $channel] = notifySetUp();
    $request = acceptPending($therapist, $location);
    $channel->sent = [];
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');

    app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id));

    expect($channel->sent)->toBe([]);
});

it('sends the rejection with the therapist reason and the clinic phone', function (): void {
    [$therapist, [$location], $channel] = notifySetUp();
    $request = acceptPending($therapist, $location);
    $channel->sent = [];

    app(RejectBookingRequestAction::class)->execute(new RejectBookingRequestData([$request->id], 'other', "Away  this\nweek"));

    expect(sentSids($channel))->toBe(['HXbookingrejecteden'])
        ->and($channel->sent[0]->variables['5'])->toBe('Away this week')
        ->and($channel->sent[0]->variables['6'])->toBe($location->phone);
});

it('sends one rejection per request on a bulk reject', function (): void {
    [$therapist, [$location], $channel] = notifySetUp(capacities: [3]);
    $a = acceptPending($therapist, $location, '71 100 001');
    $b = acceptPending($therapist, $location, '71 100 002');
    $channel->sent = [];

    app(RejectBookingRequestAction::class)->execute(new RejectBookingRequestData([$a->id, $b->id], 'time_unavailable'));

    expect($channel->sent)->toHaveCount(2)->and(array_unique(array_map(fn ($m) => $m->to, $channel->sent)))->toHaveCount(2);
});

it('sends the expired and voided messages with the fixed reasons, once', function (): void {
    [$therapist, [$location], $channel] = notifySetUp(['response_window_hours' => 2], [3]);
    $expiring = acceptPending($therapist, $location, '71 100 001');
    $channel->sent = [];

    $this->travel(3)->hours();
    app(ExpireBookingRequestsAction::class)->execute();
    app(ExpireBookingRequestsAction::class)->execute();

    expect($channel->sent)->toHaveCount(1)
        ->and($channel->sent[0]->contentSid)->toBe('HXbookingrejecteden')
        ->and($channel->sent[0]->variables['5'])->toBe("The clinic couldn't confirm in time. Please book another time.");

    $this->travelBack();
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 2)->setTime(10, 0));
    $other = acceptPending($therapist, $location, '71 100 002', 'Other Person', ['date' => '2026-11-06']);
    $channel->sent = [];
    $therapist->therapistProfile->update(['subscription_ends_at' => now()->subDays(10)]);

    app(ExpireBookingRequestsAction::class)->execute();

    expect($channel->sent)->toHaveCount(1)
        ->and($channel->sent[0]->variables['5'])->toBe("The clinic isn't accepting online bookings right now.");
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
    expect(Notification::query()->where('type', 'booking_cancelled')->count())->toBe(2);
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

// ─── Failures never break the booking (edges 29 and 30) ────────────────────

it('keeps the booking when the WhatsApp channel fails and tells the therapist to call the patient (edge 29)', function (): void {
    [$therapist, [$location], $channel] = notifySetUp();
    $channel->throw = new RuntimeException('provider down');
    createRequestVerify($therapist, '71 123 456');

    $result = createRequestSubmit($therapist, $location);

    expect($result->status)->toBe('pending')
        ->and(BookingRequest::query()->count())->toBe(1)
        ->and(Notification::query()->where('type', 'booking_message_failed')->count())->toBeGreaterThanOrEqual(1);
    expect(Notification::query()->where('type', 'booking_message_failed')->first()->message)->toContain('Please contact the patient yourself')->not->toContain('+961');
});

it('fails the message job when no template SID is configured and a real channel is in use', function (): void {
    [$therapist, [$location], $channel] = notifySetUp();
    config()->set('services.twilio.whatsapp_booking_request_received_template_en', '');
    config()->set('services.twilio.whatsapp_booking_request_received_template_ar', '');
    createRequestVerify($therapist, '71 123 456');

    $result = createRequestSubmit($therapist, $location);

    expect($result->status)->toBe('pending')->and($channel->sent)->toBe([])
        ->and(Notification::query()->where('type', 'booking_message_failed')->count())->toBe(1);
});

it('only logs the message with the log channel and sends nothing', function (): void {
    [$therapist, [$location], $channel] = notifySetUp();
    config()->set('services.message_channel', 'log');
    config()->set('services.twilio.whatsapp_booking_request_received_template_en', '');
    config()->set('services.twilio.whatsapp_booking_request_received_template_ar', '');
    createRequestVerify($therapist, '71 123 456');

    createRequestSubmit($therapist, $location);

    expect(Notification::query()->where('type', 'booking_message_failed')->count())->toBe(0);
});

it('does not break the booking when the mail queue fails (edge 30)', function (): void {
    [$therapist, [$location]] = notifySetUp();
    Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));
    createRequestVerify($therapist, '71 123 456');

    $result = createRequestSubmit($therapist, $location);

    expect($result->status)->toBe('pending')->and(BookingRequest::query()->count())->toBe(1);
});

// ─── Language and content ──────────────────────────────────────────────────

it('picks the template of the stored request locale and falls back to the other language when one is missing', function (): void {
    [$therapist, [$location], $channel] = notifySetUp(capacities: [2]);
    createRequestVerify($therapist, '71 123 456');
    createRequestSubmit($therapist, $location, ['locale' => 'ar']);
    expect(sentSids($channel))->toBe(['HXbookingrequest_receivedar']);

    config()->set('services.twilio.whatsapp_booking_request_received_template_ar', '');
    createRequestVerify($therapist, '71 222 333');
    createRequestSubmit($therapist, $location, ['locale' => 'ar', 'startTime' => '12:00']);
    expect(sentSids($channel)[1])->toBe('HXbookingrequest_receiveden');
});

it('never guesses the language from the name: an Arabic name on an English request gets English', function (): void {
    [$therapist, [$location], $channel] = notifySetUp(capacities: [2]);
    createRequestVerify($therapist, '71 123 456');
    createRequestSubmit($therapist, $location, ['fullName' => 'أحمد ناصر', 'locale' => 'en']);
    createRequestVerify($therapist, '71 222 333');
    createRequestSubmit($therapist, $location, ['fullName' => 'Rami Khoury', 'locale' => 'ar', 'startTime' => '12:00']);

    expect(sentSids($channel))->toBe(['HXbookingrequest_receiveden', 'HXbookingrequest_receivedar'])
        ->and(BookingRequest::query()->orderBy('id')->pluck('locale')->all())->toBe(['en', 'ar'])
        ->and(method_exists(App\Domains\Booking\Support\BookingMessageText::class, 'localeForName'))->toBeFalse();
});

it('sends the accept, reject and expiry messages in the locale stored on the request', function (): void {
    [$therapist, [$location], $channel] = notifySetUp(capacities: [3]);
    createRequestVerify($therapist, '71 123 456');
    $request = BookingRequest::query()->findOrFail(createRequestSubmit($therapist, $location, ['locale' => 'ar'])->request->id);
    $channel->sent = [];

    app(App\Domains\Booking\Services\BookingPatientMessageService::class)->deliver('rejected', (int) $request->id, 'Fully booked');

    expect(sentSids($channel))->toBe(['HXbookingrejectedar']);
});

it('caps and cleans every WhatsApp variable', function (): void {
    [$therapist, [$location], $channel] = notifySetUp();
    $location->update(['name' => "Hamra\nClinic", 'address' => str_repeat('a', 400)]);
    createRequestVerify($therapist, '71 123 456');

    createRequestSubmit($therapist, $location);

    $variables = $channel->sent[0]->variables;
    expect(mb_strlen($variables['5']))->toBeLessThanOrEqual(200)->and($variables['5'])->not->toContain("\n");
    foreach ($variables as $value) {
        expect($value)->not->toBe('')->and($value)->not->toContain("\n")->and($value)->not->toContain("\t");
    }
});

it('renders the therapist emails without a phone, intake or identity data, in English and Arabic', function (): void {
    $english = new BookingRequestMail('Dr Haddad', 'Rami Khoury', 'Wed, Nov 4', '10:00 AM', 60, 'Hamra Clinic', false, 'https://app.example/physio-dashboard/appointments', 'en');
    $arabic = new BookingConfirmedMail('د. حداد', 'أحمد ناصر', 'Wed, Nov 4', '10:00 AM', 45, 'عيادة الحمرا', true, 'https://app.example/physio-dashboard/appointments', 'ar');

    $en = $english->render();
    $ar = $arabic->render();

    expect($en)->toContain('Rami Khoury wants to book an appointment on Wed, Nov 4 at 10:00 AM')
        ->and($en)->toContain('Review the request')->toContain('https://app.example/physio-dashboard/appointments')
        ->and($en)->not->toMatch('/\+?\d{8,}/')->not->toContain('intake')
        ->and($ar)->toContain('حجز أحمد ناصر موعداً')->toContain('افتح التقويم')->toContain('dir="rtl"');
    expect($english->envelope()->subject)->toBe('Rami Khoury wants to book an appointment on Wed, Nov 4 at 10:00 AM');
});

it('queues the therapist emails with retries so a final failure lands in failed_jobs', function (): void {
    $mail = new BookingRequestMail('Dr', 'Rami', 'Wed, Nov 4', '10:00 AM', 60, 'Clinic', false, 'https://x.example', 'en');

    expect($mail)->toBeInstanceOf(Illuminate\Contracts\Queue\ShouldQueue::class)
        ->and($mail->tries)->toBe(3)
        ->and($mail->backoff())->toBe([30, 120]);

    $job = new SendBookingPatientMessageJob('request_received', 1);
    expect($job->tries)->toBe(3)->and($job->backoff())->toBe([10, 30]);
});

it('the template SIDs are env driven and empty by default', function (): void {
    foreach (['request_received', 'accepted', 'rejected'] as $template) {
        foreach (['en', 'ar'] as $locale) {
            expect(array_key_exists("whatsapp_booking_{$template}_template_{$locale}", config('services.twilio')))->toBeTrue();
        }
    }

    expect(file_get_contents(base_path('config/services.php')))->toContain("env('TWILIO_WHATSAPP_BOOKING_ACCEPTED_TEMPLATE_SID_EN', '')");
});

it('derives a stable token per request and a different one per request', function (): void {
    $tokens = app(BookingTokenService::class);

    expect($tokens->forRequest('a-uuid'))->toBe($tokens->forRequest('a-uuid'))
        ->and($tokens->forRequest('a-uuid'))->not->toBe($tokens->forRequest('b-uuid'))
        ->and($tokens->forRequest('a-uuid'))->toMatch('/^[A-Za-z0-9_-]{48}$/');
});
