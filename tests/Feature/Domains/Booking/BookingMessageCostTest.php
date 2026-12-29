<?php

declare(strict_types=1);

/*
 * What booking sends, and to whom (message cost rules): a new patient gets WhatsApp, a returning one
 * gets none, changes wait and only the final state goes out, and patients have a change limit.
 */

use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\Actions\CancelAppointmentByPatientAction;
use App\Domains\Booking\Actions\ChangeAppointmentByPatientAction;
use App\Domains\Booking\Actions\CreateBookingRequestAction;
use App\Domains\Booking\Actions\ExpireBookingRequestsAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\ManageChangeResult;
use App\Domains\Booking\Enums\BookingAcceptResolution;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Jobs\SendBookingChangeNoticeJob;
use App\Domains\Booking\Jobs\SendBookingTherapistChangeMailJob;
use App\Domains\Booking\Mail\BookingCancelledByPatientMail;
use App\Domains\Booking\Mail\BookingChangedByPatientMail;
use App\Domains\Booking\Mail\BookingConfirmedMail;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Presentation\BookingPortalCopy;
use App\Domains\Booking\Services\BookingPortalService;
use App\Domains\Booking\Services\BookingTherapistNotifier;
use App\Domains\Booking\Services\BookingUntoldPatients;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Settings\Services\AdminSettingService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/CreateRequestTestHelpers.php';
require_once __DIR__.'/Support/OtpTestHelpers.php';

/** Monday 2 Nov 2026 10:00 Beirut; bookings are for Wednesday 4 Nov. */
function costSetUp(array $settings = []): array
{
    [$therapist, $locations] = createRequestSetUp(array_merge(['cancel_cutoff_hours' => 1], $settings), [2]);
    config()->set('booking.patient_updates', true);
    Mail::fake();
    app(AdminSettingService::class)->getOrCreate()->update(['whatsapp_reminders_enabled' => true]);
    $channel = new OtpRecordingChannel;
    app()->instance(IMessageChannel::class, $channel);
    test()->actingAs($therapist);

    return [$therapist, $locations[0], $channel];
}

/** A new patient asked for 10:00 and was accepted. */
function costNew($therapist, $location): array
{
    createRequestPhone($therapist, '71 123 456');
    $result = createRequestSubmit($therapist, $location);
    app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($result->request->id, BookingAcceptResolution::Auto, null, null));
    $request = BookingRequest::query()->findOrFail($result->request->id);

    return [$request, AppointmentSchedule::query()->findOrFail($request->appointment_schedule_id), $result->plainToken];
}

/** A returning patient booked $time, in the language $locale. */
function costReturning($therapist, $location, string $time = '10:00', string $locale = 'en', string $phone = '70 222 333', string $first = 'Ahmad'): array
{
    $patient = createRequestPatient($therapist, $phone, $first);
    createRequestPhone($therapist, $phone);
    $result = createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'bookingCode' => bookingCodeFor($patient), 'fullName' => null, 'startTime' => $time, 'locale' => $locale]);
    expect($result->status)->toBe('confirmed');

    return [BookingRequest::query()->findOrFail($result->request->id), AppointmentSchedule::query()->findOrFail($result->appointmentId), $result->plainToken, $patient];
}

function costMove(AppointmentSchedule $appointment, string $time, string $date = '2026-11-04'): void
{
    $appointment->refresh();
    app(AppointmentService::class)->update(new UpdateAppointmentData(
        $appointment->id, $date, $time, (int) $appointment->duration, $appointment->type,
        $appointment->injury_id, $appointment->notes, $appointment->location_type, $appointment->therapist_location_id,
    ), (int) $appointment->therapist_id);
}

function costCancel(AppointmentSchedule $appointment): void
{
    app(AppointmentService::class)->cancel((int) $appointment->id, (int) $appointment->therapist_id);
}

/** @return list<string> */
function costTemplates(OtpRecordingChannel $channel): array
{
    return array_values(array_filter(array_map(
        static fn ($m): ?string => str_starts_with((string) $m->template?->template->metaName(), 'booking_') ? $m->template->template->metaName() : null,
        $channel->sent,
    )));
}

/** Runs the waiting jobs in the order they were queued, as the queue would once they are due. */
function costRunWaiting(): void
{
    foreach (Queue::pushed(SendBookingChangeNoticeJob::class) as $job) {
        app()->call([$job, 'handle']);
    }

    foreach (Queue::pushed(SendBookingTherapistChangeMailJob::class) as $job) {
        app()->call([$job, 'handle']);
    }
}

function costFakeQueue(): void
{
    Queue::fake([SendBookingChangeNoticeJob::class, SendBookingTherapistChangeMailJob::class]);
}

it('a new patient accepted message carries the place and the private link, never the file number or the booking code', function (): void {
    [$therapist, $location, $channel] = costSetUp();
    [$request] = costNew($therapist, $location);

    $message = $channel->sent[array_key_last($channel->sent)];
    $patient = $request->patient()->first();
    $all = implode('|', [...$message->template->bodyParameters, ...$message->template->buttonParameters]);

    expect(costTemplates($channel))->toBe(['booking_accepted'])
        ->and((string) $patient->file_no)->not->toBe('')
        ->and((string) bookingCodeFor($patient))->not->toBe('')
        ->and($message->template->bodyParameters)->toHaveCount(12)
        ->and($all)->not->toContain((string) $patient->file_no)
        ->and($all)->not->toContain((string) bookingCodeFor($patient))
        ->and($message->template->buttonParameters)->toHaveCount(2);
});

it('a returning patient gets no booking WhatsApp: booked, moved or cancelled', function (): void {
    [$therapist, $location, $channel] = costSetUp();
    [, $appointment] = costReturning($therapist, $location);
    costMove($appointment, '11:00');
    costCancel($appointment);

    expect(costTemplates($channel))->toBe([]);
});

it('no message and no template for an expired request', function (): void {
    [$therapist, $location, $channel] = costSetUp();
    createRequestPhone($therapist, '71 123 456');
    $request = BookingRequest::query()->findOrFail(createRequestSubmit($therapist, $location)->request->id);
    $request->forceFill(['expires_at' => now()->subMinute()])->save();

    app(ExpireBookingRequestsAction::class)->execute();

    expect($request->refresh()->status->value)->toBe('expired')
        ->and(costTemplates($channel))->toBe([])
        ->and(array_map(static fn ($c) => $c->name, WhatsAppTemplate::cases()))->not->toContain('BookingExpired');
});

it('changes wait 5 minutes and only the final time is sent', function (): void {
    [$therapist, $location, $channel] = costSetUp();
    [, $appointment] = costNew($therapist, $location);
    $channel->sent = [];
    costFakeQueue();

    costMove($appointment, '11:00');
    costMove($appointment, '12:00');

    Queue::assertPushed(SendBookingChangeNoticeJob::class, 2);
    Queue::assertPushed(SendBookingChangeNoticeJob::class, fn ($job): bool => CarbonImmutable::instance($job->delay)->equalTo(CarbonImmutable::now()->addMinutes(5)));
    expect($channel->sent)->toBe([]);

    costRunWaiting();

    expect(costTemplates($channel))->toBe(['booking_changed'])
        ->and(implode('|', $channel->sent[0]->template->bodyParameters))->toContain('12:00 PM')->not->toContain('11:00 AM');
});

it('moved and moved back sends nothing', function (): void {
    [$therapist, $location, $channel] = costSetUp();
    [, $appointment] = costNew($therapist, $location);
    $channel->sent = [];
    costFakeQueue();

    costMove($appointment, '11:00');
    costMove($appointment, '10:00');
    costRunWaiting();

    expect($channel->sent)->toBe([]);
});

it('moved then cancelled sends only the cancel, naming the time the patient knows', function (): void {
    [$therapist, $location, $channel] = costSetUp();
    [, $appointment] = costNew($therapist, $location);
    $channel->sent = [];
    costFakeQueue();

    costMove($appointment, '11:00');
    costCancel($appointment);
    costRunWaiting();

    expect(costTemplates($channel))->toBe(['booking_cancelled'])
        ->and(implode('|', $channel->sent[0]->template->bodyParameters))->toContain('10:00 AM')->not->toContain('11:00 AM');
});

it('a deleted appointment is told as cancelled', function (): void {
    [$therapist, $location, $channel] = costSetUp();
    [, $appointment] = costNew($therapist, $location);
    $channel->sent = [];

    app(AppointmentService::class)->delete((int) $appointment->id, (int) $therapist->id);

    expect(costTemplates($channel))->toBe(['booking_cancelled']);
});

it('within 2 hours of the appointment the message goes at once', function (): void {
    [$therapist, $location] = costSetUp();
    [, $appointment] = costNew($therapist, $location);
    costFakeQueue();
    test()->travelTo(CarbonImmutable::parse('2026-11-04 08:30', 'Asia/Beirut'));

    costMove($appointment, '14:00');

    Queue::assertPushed(SendBookingChangeNoticeJob::class, fn ($job): bool => CarbonImmutable::instance($job->delay)->equalTo(CarbonImmutable::now()));
});

it('a time changed back and forward again is told again', function (): void {
    [$therapist, $location, $channel] = costSetUp();
    [, $appointment] = costNew($therapist, $location);
    $channel->sent = [];
    // The accept plus three notices to one number inside an hour: room for all of them.
    config()->set('booking.whatsapp_template_per_phone_per_hour', 10);

    // The sync queue runs each notice at once, as three separate waits would.
    costMove($appointment, '11:00');
    costMove($appointment, '12:00');
    costMove($appointment, '11:00');

    expect(costTemplates($channel))->toBe(['booking_changed', 'booking_changed', 'booking_changed']);
});

it('a returning patient moved by the therapist is listed as not told, in their language, until messaged', function (): void {
    [$therapist, $location] = costSetUp();
    [$request, $appointment] = costReturning($therapist, $location, '10:00', 'ar');
    $untold = app(BookingUntoldPatients::class);

    expect($untold->rows($therapist->id))->toBe([]);

    costMove($appointment, '11:00');
    $row = $untold->rows($therapist->id)[0];
    $text = rawurldecode((string) parse_url((string) $row['whatsAppUrl'], PHP_URL_QUERY));

    expect($row['kind'])->toBe('changed')
        ->and($row['whatsAppUrl'])->toStartWith('https://wa.me/96170222333?text=')
        ->and($text)->toContain('تم تغيير موعدك', '11:00', 'د. ')
        ->and($text)->not->toContain('Dr.');

    expect($untold->markTold($therapist->id + 1, $request->id))->toBeFalse()
        ->and($untold->markTold($therapist->id, $request->id))->toBeTrue()
        ->and($untold->rows($therapist->id))->toBe([]);

    costCancel($appointment);

    expect($untold->rows($therapist->id)[0]['kind'])->toBe('cancelled');
});

it('a returning patient moved and moved back is not listed', function (): void {
    [$therapist, $location] = costSetUp();
    [, $appointment] = costReturning($therapist, $location);

    costMove($appointment, '11:00');
    costMove($appointment, '10:00');

    expect(app(BookingUntoldPatients::class)->rows($therapist->id))->toBe([]);
});

it('a child appointment is messaged on the guardian number', function (): void {
    [$therapist, $location] = costSetUp();
    $parent = createRequestPatient($therapist, '70 222 333');
    $child = createRequestDependent($therapist, $parent);
    createRequestPhone($therapist, '70 222 333');
    $result = createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'bookingCode' => bookingCodeFor($child), 'patientId' => $child->id, 'fullName' => null]);
    expect($result->status)->toBe('confirmed');

    costMove(AppointmentSchedule::query()->findOrFail($result->appointmentId), '11:00');
    $row = app(BookingUntoldPatients::class)->rows($therapist->id)[0];

    expect($row['name'])->toStartWith('Lina')
        ->and($row['whatsAppUrl'])->toStartWith('https://wa.me/96170222333?');
});

it('the therapist marks a patient told through the calendar API', function (): void {
    [$therapist, $location] = costSetUp();
    [, $appointment] = costReturning($therapist, $location);
    costMove($appointment, '11:00');

    $sheet = $this->actingAs($therapist)->getJson('/api/physio/booking-requests')->assertOk();
    $id = $sheet->json('data.untold.0.id') ?? $sheet->json('untold.0.id');
    expect($id)->toBeString();

    $this->actingAs($therapist)->postJson('/api/physio/booking-requests/'.$id.'/told')->assertOk()->assertJsonPath('data.told', true);
    expect(app(BookingUntoldPatients::class)->rows($therapist->id))->toBe([]);
});

it('a new patient own cancel sends them nothing and emails the therapist once, after the wait', function (): void {
    [$therapist, $location, $channel] = costSetUp();
    [, , $token] = costNew($therapist, $location);
    $channel->sent = [];
    costFakeQueue();
    $before = Notification::query()->where('to_user_id', $therapist->id)->count();

    app(CancelAppointmentByPatientAction::class)->execute($token);

    // In-app at once, the email after the wait.
    expect(Notification::query()->where('to_user_id', $therapist->id)->count())->toBe($before + 1);
    Mail::assertNotQueued(BookingCancelledByPatientMail::class);

    costRunWaiting();

    expect($channel->sent)->toBe([]);
    Mail::assertQueuedCount(2); // the request email and this one
    Mail::assertQueued(BookingCancelledByPatientMail::class, 1);
});

it('two patient changes are one email with the final time, and in-app for each', function (): void {
    [$therapist, $location] = costSetUp();
    [, , $token] = costReturning($therapist, $location);
    costFakeQueue();
    $before = Notification::query()->where('to_user_id', $therapist->id)->count();
    $change = app(ChangeAppointmentByPatientAction::class);

    $change->execute($token, (int) $location->id, '2026-11-04', '11:00');
    $change->execute($token, (int) $location->id, '2026-11-04', '12:00');

    expect(Notification::query()->where('to_user_id', $therapist->id)->count())->toBe($before + 2);
    Mail::assertNotQueued(BookingChangedByPatientMail::class);

    costRunWaiting();

    Mail::assertQueued(BookingChangedByPatientMail::class, 1);
    Mail::assertQueued(BookingChangedByPatientMail::class, fn ($mail): bool => $mail->timeLabel === '12:00 PM');
});

it('a patient change and change back emails nothing; change then cancel emails only the cancel', function (): void {
    [$therapist, $location] = costSetUp();
    [, , $token] = costReturning($therapist, $location);
    costFakeQueue();
    $change = app(ChangeAppointmentByPatientAction::class);

    $change->execute($token, (int) $location->id, '2026-11-04', '11:00');
    $change->execute($token, (int) $location->id, '2026-11-04', '10:00');
    costRunWaiting();
    Mail::assertNotQueued(BookingChangedByPatientMail::class);

    BookingRequest::query()->update(['patient_change_count' => 0]);
    Queue::fake([SendBookingTherapistChangeMailJob::class]);
    $change->execute($token, (int) $location->id, '2026-11-04', '11:00');
    app(CancelAppointmentByPatientAction::class)->execute($token);
    costRunWaiting();

    Mail::assertNotQueued(BookingChangedByPatientMail::class);
    Mail::assertQueued(BookingCancelledByPatientMail::class, 1);
});

it('a patient can change twice, then is told to contact the clinic', function (): void {
    [$therapist, $location] = costSetUp();
    [$request, , $token] = costReturning($therapist, $location);
    $change = app(ChangeAppointmentByPatientAction::class);

    expect($change->execute($token, (int) $location->id, '2026-11-04', '11:00')->status)->toBe(ManageChangeResult::CHANGED)
        ->and($change->execute($token, (int) $location->id, '2026-11-04', '12:00')->status)->toBe(ManageChangeResult::CHANGED)
        ->and($change->execute($token, (int) $location->id, '2026-11-04', '13:00')->status)->toBe(ManageChangeResult::NOT_ALLOWED)
        ->and($request->refresh()->patient_change_count)->toBe(2);

    $this->get('/booking/'.$token)->assertOk()->assertSee('changeLimit', false);
});

it('the change limit follows the therapist setting', function (int $limit, string $first): void {
    [$therapist, $location] = costSetUp();
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['max_patient_changes' => $limit]);
    [, , $token] = costReturning($therapist, $location);

    expect(app(ChangeAppointmentByPatientAction::class)->execute($token, (int) $location->id, '2026-11-04', '11:00')->status)->toBe($first);
})->with([[0, ManageChangeResult::NOT_ALLOWED], [1, ManageChangeResult::CHANGED]]);

it('from the account a confirmed booking answers with the popup details', function (): void {
    [$therapist, $location] = costSetUp();
    $patient = createRequestPatient($therapist, '70 222 333');

    $result = app(CreateBookingRequestAction::class)->executeForPortal(createRequestData($therapist, $location, ['patientId' => $patient->id]), $patient->user);
    $saved = BookingPortalCopy::saved($result);

    expect($saved['when'])->toContain('4 Nov 2026', '10:00')
        ->and($saved['location'])->toBe($location->name)
        ->and($saved['url'])->toContain('/booking/')
        ->and(rawurldecode($saved['whatsAppUrl']))->toStartWith('https://wa.me/?text=')->toContain($saved['url']);
});

it('a read only therapist takes no booking and no cancel from the account', function (): void {
    [$therapist, $location] = costSetUp();
    [, $appointment, , $patient] = costReturning($therapist, $location);
    $portal = app(BookingPortalService::class);
    $viewer = $patient->user;
    $requestId = (int) BookingRequest::query()->value('id');

    expect($portal->requestsFor($viewer)[0]['readOnly'])->toBeFalse();

    $therapist->therapistProfile->forceFill(['subscription_ends_at' => now()->subDays(10)])->save();
    app()->forgetScopedInstances();

    expect($portal->bookableTherapists($viewer))->toBe([])
        ->and($portal->requestsFor($viewer)[0]['readOnly'])->toBeTrue()
        ->and(app(CancelAppointmentByPatientAction::class)->executeForPortal($requestId, $viewer)->status)->toBe('not_allowed')
        ->and($appointment->refresh()->status->value)->toBe('scheduled');
});

/** Moves a returning patient's booking through the real change action, $minutes after the last step. */
function quietChange(string $token, $location, string $time, int $minutes = 0): void
{
    test()->travel($minutes)->minutes();
    app(ChangeAppointmentByPatientAction::class)->execute($token, (int) $location->id, '2026-11-04', $time);
}

it('S47 three changes in four minutes are one therapist email with the final state, in-app each time', function (): void {
    [$therapist, $location] = costSetUp(['max_patient_changes' => 3]);
    config()->set('booking.notice_delay_minutes', 30);
    config()->set('booking.therapist_email_quiet_minutes', 5);
    [, , $token] = costReturning($therapist, $location);
    costFakeQueue();
    $before = Notification::query()->where('to_user_id', $therapist->id)->count();

    quietChange($token, $location, '11:00');
    quietChange($token, $location, '12:00', 2);
    quietChange($token, $location, '13:00', 2);

    expect(Notification::query()->where('to_user_id', $therapist->id)->count())->toBe($before + 3);
    $last = Queue::pushed(SendBookingTherapistChangeMailJob::class)->last();
    expect(CarbonImmutable::instance($last->delay)->equalTo(now()->addMinutes(5)))->toBeTrue();
    Mail::assertNotQueued(BookingChangedByPatientMail::class);

    $this->travel(5)->minutes();
    costRunWaiting();

    Mail::assertQueued(BookingChangedByPatientMail::class, 1);
    Mail::assertQueued(BookingChangedByPatientMail::class, fn ($mail): bool => $mail->timeLabel === '1:00 PM');
});

it('S48 a change and change back inside the quiet window sends no email', function (): void {
    [$therapist, $location] = costSetUp(['max_patient_changes' => 3]);
    [, , $token] = costReturning($therapist, $location);
    costFakeQueue();

    quietChange($token, $location, '11:00');
    quietChange($token, $location, '10:00', 1);
    $this->travel(5)->minutes();
    costRunWaiting();

    Mail::assertNotQueued(BookingChangedByPatientMail::class);
    Mail::assertNotQueued(BookingCancelledByPatientMail::class);
});

it('S49 a patient cancel is one therapist email', function (): void {
    [$therapist, $location] = costSetUp();
    [, , $token] = costReturning($therapist, $location);
    costFakeQueue();

    app(CancelAppointmentByPatientAction::class)->execute($token);
    $this->travel(5)->minutes();
    costRunWaiting();

    Mail::assertQueued(BookingCancelledByPatientMail::class, 1);
});

it('S50 two patients changing in the same minutes get two separate emails', function (): void {
    [$therapist, $location] = costSetUp();
    [, , $first] = costReturning($therapist, $location);
    [, , $second] = costReturning($therapist, $location, '12:00', 'en', '70 444 555', 'Layla');
    costFakeQueue();

    quietChange($first, $location, '11:00');
    quietChange($second, $location, '13:00', 1);
    $this->travel(5)->minutes();
    costRunWaiting();

    Mail::assertQueued(BookingChangedByPatientMail::class, 2);
});

it('S50 one patient with two changed bookings gets one email naming both', function (): void {
    [$therapist, $location] = costSetUp();
    [$one, , $first, $patient] = costReturning($therapist, $location);
    $two = createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'bookingCode' => bookingCodeFor($patient), 'fullName' => null, 'startTime' => '14:00']);
    costFakeQueue();

    quietChange($first, $location, '11:00');
    quietChange($two->plainToken, $location, '16:00', 1);
    $this->travel(5)->minutes();
    costRunWaiting();

    Mail::assertQueued(BookingChangedByPatientMail::class, 1);
    Mail::assertQueued(BookingChangedByPatientMail::class, fn ($mail): bool => count($mail->moreLines) === 1);
});

it('S46 the therapist editing a returning appointment sends no message and no email', function (): void {
    [$therapist, $location, $channel] = costSetUp();
    [, $appointment] = costReturning($therapist, $location);
    $channel->sent = [];
    costFakeQueue();

    costMove($appointment, '11:00');
    $this->travel(10)->minutes();
    costRunWaiting();

    expect($channel->sent)->toBe([]);
    Mail::assertNotQueued(BookingChangedByPatientMail::class);
    Mail::assertNotQueued(BookingCancelledByPatientMail::class);
});

it('S56 when the mail transport throws the in-app notice is still created', function (): void {
    [$therapist, $location] = costSetUp();
    [, , $token] = costReturning($therapist, $location);
    $before = Notification::query()->where('to_user_id', $therapist->id)->count();
    Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));

    app(CancelAppointmentByPatientAction::class)->execute($token);
    app(BookingTherapistNotifier::class)->appointmentCancelledByPatient(BookingRequest::query()->latest('id')->value('id'));

    expect(Notification::query()->where('to_user_id', $therapist->id)->count())->toBeGreaterThan($before);
});

it('a returning patient booking waits the quiet window for its email, in-app at once', function (): void {
    [$therapist, $location] = costSetUp();
    costFakeQueue();

    costReturning($therapist, $location);

    expect(Notification::query()->where('to_user_id', $therapist->id)->where('type', 'booking_confirmed')->count())->toBe(1);
    Mail::assertNotQueued(BookingConfirmedMail::class);
    $job = Queue::pushed(SendBookingTherapistChangeMailJob::class)->last();
    expect(CarbonImmutable::instance($job->delay)->equalTo(now()->addMinutes(5)))->toBeTrue();

    $this->travel(5)->minutes();
    costRunWaiting();

    Mail::assertQueued(BookingConfirmedMail::class, 1);
});

it('S47 a booking and two changes in four minutes are one therapist email with the final state', function (): void {
    [$therapist, $location] = costSetUp(['max_patient_changes' => 3]);
    costFakeQueue();

    [, , $token] = costReturning($therapist, $location);
    quietChange($token, $location, '11:00', 2);
    quietChange($token, $location, '12:00', 2);
    $this->travel(5)->minutes();
    costRunWaiting();

    Mail::assertQueued(BookingConfirmedMail::class, 1);
    Mail::assertQueued(BookingConfirmedMail::class, fn ($mail): bool => $mail->timeLabel === '12:00 PM');
    Mail::assertNotQueued(BookingChangedByPatientMail::class);
});

it('a booking cancelled inside the quiet window sends the therapist no email, the in-app notices stay', function (): void {
    [$therapist, $location] = costSetUp();
    costFakeQueue();

    [, , $token] = costReturning($therapist, $location);
    app(CancelAppointmentByPatientAction::class)->execute($token);
    $this->travel(5)->minutes();
    costRunWaiting();

    Mail::assertNothingQueued();
    expect(Notification::query()->where('to_user_id', $therapist->id)->whereIn('type', ['booking_confirmed', 'booking_cancelled'])->count())->toBe(2);
});

it('a booked email already sent is followed by a changed email for a later change', function (): void {
    [$therapist, $location] = costSetUp(['max_patient_changes' => 3]);
    costFakeQueue();

    [, , $token] = costReturning($therapist, $location);
    $this->travel(5)->minutes();
    costRunWaiting();
    quietChange($token, $location, '11:00', 1);
    $this->travel(5)->minutes();
    costRunWaiting();

    Mail::assertQueued(BookingConfirmedMail::class, 1);
    Mail::assertQueued(BookingChangedByPatientMail::class, 1);
});

it('a booking email respects the therapist notify_email switch', function (): void {
    [$therapist, $location] = costSetUp();
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['notify_email' => false]);
    costFakeQueue();

    costReturning($therapist, $location);
    $this->travel(5)->minutes();
    costRunWaiting();

    Mail::assertNothingQueued();
});
