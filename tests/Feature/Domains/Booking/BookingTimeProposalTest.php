<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\Actions\AnswerTimeProposalAction;
use App\Domains\Booking\Actions\CatchUpOverdueTimeProposalsAction;
use App\Domains\Booking\Actions\ExpireBookingRequestsAction;
use App\Domains\Booking\Actions\ProposeBookingTimeAction;
use App\Domains\Booking\Actions\RejectBookingRequestAction;
use App\Domains\Booking\Actions\SendBookingTimeProposalAction;
use App\Domains\Booking\Actions\SendTimeProposalNowAction;
use App\Domains\Booking\Actions\WithdrawTimeProposalAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\AcceptBookingRequestResult;
use App\Domains\Booking\DTO\CreateBookingBlockData;
use App\Domains\Booking\DTO\RejectBookingRequestData;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\DTO\TimeProposalResult as R;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus as Status;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Jobs\NotifyTherapistOfBookingRequestJob;
use App\Domains\Booking\Jobs\SendBookingConfirmedWhatsAppJob;
use App\Domains\Booking\Jobs\SendBookingPatientMessageJob;
use App\Domains\Booking\Jobs\SendBookingTimeProposalJob;
use App\Domains\Booking\Mail\BookingConfirmedMail;
use App\Domains\Booking\Mail\BookingProposalNotSentMail;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Presentation\AppointmentCalendarFeed;
use App\Domains\Booking\Services\BookingBlockImpactService;
use App\Domains\Booking\Services\BookingPatientMessageBuilder;
use App\Domains\Booking\Services\BookingRequestSheetService;
use App\Domains\Booking\Services\BookingTokenService;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Models\Patient;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/Support/AcceptTestHelpers.php';
require_once __DIR__.'/Support/OtpTestHelpers.php';

/** Monday 2 Nov 10:00; the request asks for Wednesday 4 Nov 10:00. */
const PROPOSE_DATE = '2026-11-05';

const PROPOSE_TIME = '11:30';

function proposalSetUp(array $settings = []): array
{
    [$therapist, [$location]] = acceptSetUp($settings);
    config()->set('booking.patient_updates', false);

    return [$therapist, $location, acceptPending($therapist, $location, overrides: ['verified' => true])];
}

/** Saves the time as a draft: the message waits for its delay. */
function proposeDraft(BookingRequest $request, string $date = PROPOSE_DATE, string $time = PROPOSE_TIME): R
{
    return app(ProposeBookingTimeAction::class)->execute($request->id, $date, $time);
}

/** Runs the delayed send as the queue would, with the draft's own version. */
function runProposalSend(BookingRequest $request): void
{
    app(SendBookingTimeProposalAction::class)->execute($request->id, (int) $request->refresh()->proposal_version);
}

/** Saves the time, lets the delay pass and sends it: the patient holds the proposal. */
function propose(BookingRequest $request, string $date = PROPOSE_DATE, string $time = PROPOSE_TIME): R
{
    $result = proposeDraft($request, $date, $time);

    if ($result->status === R::PROPOSED) {
        test()->travel((int) config('booking.proposal_send_delay_minutes'))->minutes();
        runProposalSend($request);
    }

    return $result;
}

function answer(BookingRequest $request, bool $confirm, ?int $version = null): R
{
    return app(AnswerTimeProposalAction::class)->execute(app(BookingTokenService::class)->forRequest((string) $request->uuid), $confirm, $version ?? (int) $request->refresh()->proposals_sent);
}

function proposalBlock(int $therapistId): void
{
    BookingBlock::factory()->create(['therapist_id' => $therapistId, 'therapist_location_id' => null, 'start_date' => PROPOSE_DATE, 'end_date' => PROPOSE_DATE, 'start_time' => null, 'end_time' => null]);
}

function slotFree(User $therapist, TherapistLocation $location, string $date, string $time): bool
{
    return app(IAvailabilityService::class)->isSlotAvailable(new SlotQueryData($therapist->id, $location->id, $date, BookingPatientType::New), $time);
}

it('holds the proposed time, frees the one asked for, and keeps it in history', function (): void {
    [$therapist, $location, $request] = proposalSetUp();

    expect(propose($request)->status)->toBe(R::PROPOSED);
    $request->refresh();

    expect($request->status)->toBe(Status::TimeProposed)
        ->and($request->date->toDateString())->toBe('2026-11-04')
        ->and($request->heldDate())->toBe(PROPOSE_DATE)
        ->and($request->heldTime())->toBe(PROPOSE_TIME)
        ->and($request->expires_at->equalTo(now()->addHours(12)))->toBeTrue()
        ->and(slotFree($therapist, $location, PROPOSE_DATE, PROPOSE_TIME))->toBeFalse()
        ->and(slotFree($therapist, $location, '2026-11-04', '10:00'))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'booking_request.time_proposed')->sole()->new_values['start_time'])->toBe('10:00');
});

it('never lets a proposal outlive its slot', function (): void {
    [, , $request] = proposalSetUp(['min_notice_hours' => 0]);

    propose($request, '2026-11-02', '15:00');

    // The slot starts at 15:00, five hours after the request was made and the delay has passed.
    expect($request->refresh()->expires_at->equalTo(now()->addHours(5)->subMinutes((int) config('booking.proposal_send_delay_minutes'))))->toBeTrue();
});

it('refuses a time the public page would not offer', function (array $settings, Closure $arrange, string $date, string $time): void {
    [$therapist, $location, $request] = proposalSetUp($settings);
    $arrange($therapist, $location);

    expect(propose($request, $date, $time)->status)->toBe(R::SLOT_UNAVAILABLE)
        ->and($request->refresh()->status)->toBe(Status::Pending);
})->with([
    'taken meanwhile' => [[], fn (User $t, TherapistLocation $l) => acceptPending($t, $l, '70 222 333', 'Sara Aoun', ['date' => PROPOSE_DATE, 'startTime' => PROPOSE_TIME, 'verified' => true]), PROPOSE_DATE, PROPOSE_TIME],
    'time off' => [[], fn (User $t) => proposalBlock($t->id), PROPOSE_DATE, PROPOSE_TIME],
    'daily cap' => [['daily_cap' => 1], fn (User $t, TherapistLocation $l) => acceptPending($t, $l, '70 222 333', 'Sara Aoun', ['date' => PROPOSE_DATE, 'startTime' => '16:00', 'verified' => true]), PROPOSE_DATE, PROPOSE_TIME],
    'under the minimum notice' => [['min_notice_hours' => 24], fn () => null, '2026-11-02', '15:00'],
    'past the horizon' => [['horizon_days' => 7], fn () => null, '2026-11-20', PROPOSE_TIME],
    'the time asked for' => [[], fn () => null, '2026-11-04', '10:00'],
]);

it('refuses a returning patient request and another therapist', function (): void {
    [, , $request] = proposalSetUp();
    $request->forceFill(['patient_type' => BookingPatientType::Returning->value])->save();

    expect(propose($request)->status)->toBe(R::NOT_ALLOWED);

    test()->actingAs(createRequestSetUp()[0]);

    expect(propose($request)->status)->toBe(R::ALREADY_HANDLED)
        ->and(app(WithdrawTimeProposalAction::class)->execute($request->id)->status)->toBe(R::ALREADY_HANDLED);
});

it('confirms into exactly one appointment at the proposed time, also on a double click', function (): void {
    [, , $request] = proposalSetUp();
    propose($request);

    expect(answer($request, true)->status)->toBe(R::CONFIRMED)
        ->and(answer($request, true)->status)->toBe(R::CONFIRMED)
        ->and(answer($request, false)->status)->toBe(R::ALREADY_HANDLED);

    $appointment = AppointmentSchedule::query()->sole();

    expect($request->refresh()->status)->toBe(Status::Accepted)
        ->and($appointment->date->toDateString())->toBe(PROPOSE_DATE)
        ->and(substr((string) $appointment->time, 0, 5))->toBe(PROPOSE_TIME);
});

it('refuses to confirm a slot that is gone and keeps the proposal', function (): void {
    [$therapist, , $request] = proposalSetUp();
    propose($request);
    proposalBlock($therapist->id);

    expect(answer($request, true)->status)->toBe(R::SLOT_UNAVAILABLE)
        ->and($request->refresh()->status)->toBe(Status::TimeProposed)
        ->and(AppointmentSchedule::query()->count())->toBe(0);
});

it('refuses to confirm after expiry', function (): void {
    [, , $request] = proposalSetUp();
    propose($request);
    test()->travel(13)->hours();

    expect(answer($request, true)->status)->toBe(R::EXPIRED)
        ->and($request->refresh()->status)->toBe(Status::Expired)
        ->and(AppointmentSchedule::query()->count())->toBe(0);
});

it('closes the request on decline and reopens the slot', function (): void {
    [$therapist, $location, $request] = proposalSetUp();
    propose($request);

    expect(answer($request, false)->status)->toBe(R::DECLINED)
        ->and($request->refresh()->status)->toBe(Status::Declined)
        ->and(slotFree($therapist, $location, PROPOSE_DATE, PROPOSE_TIME))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'booking_request.proposal_declined')->count())->toBe(1);
});

it('is closed by the expiry sweep', function (): void {
    [$therapist, $location, $request] = proposalSetUp();
    propose($request);
    test()->travel(13)->hours();

    app(ExpireBookingRequestsAction::class)->execute();

    expect($request->refresh()->status)->toBe(Status::Expired)
        ->and(slotFree($therapist, $location, PROPOSE_DATE, PROPOSE_TIME))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'booking_request.proposal_expired')->count())->toBe(1);
});

it('returns a withdrawn request to pending, holding the time asked for', function (): void {
    [$therapist, $location, $request] = proposalSetUp();
    propose($request);

    expect(app(WithdrawTimeProposalAction::class)->execute($request->id)->status)->toBe(R::WITHDRAWN)
        ->and($request->refresh()->status)->toBe(Status::Pending)
        ->and(slotFree($therapist, $location, PROPOSE_DATE, PROPOSE_TIME))->toBeTrue()
        ->and(slotFree($therapist, $location, '2026-11-04', '10:00'))->toBeFalse()
        ->and(answer($request, true)->status)->toBe(R::ALREADY_HANDLED);
});

it('blocks accept when the time asked for was taken meanwhile, and still rejects', function (): void {
    [$therapist, $location, $request] = proposalSetUp();
    propose($request);
    acceptPending($therapist, $location, '70 222 333', 'Sara Aoun', ['verified' => true]);
    app(WithdrawTimeProposalAction::class)->execute($request->id);

    expect(app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id))->status)->toBe(AcceptBookingRequestResult::ORIGINAL_SLOT_LOST);

    app(RejectBookingRequestAction::class)->execute(new RejectBookingRequestData([$request->id], 'time_unavailable'));

    expect($request->refresh()->status)->toBe(Status::Rejected);
});

it('rejects a request directly while the patient has not answered', function (): void {
    [, , $request] = proposalSetUp();
    propose($request);

    app(RejectBookingRequestAction::class)->execute(new RejectBookingRequestData([$request->id], 'time_unavailable'));

    expect($request->refresh()->status)->toBe(Status::Rejected);
});

it('refuses a time over the clinic capacity or the patient\'s own appointment', function (): void {
    [$therapist, $location, $request] = proposalSetUp();
    // Another patient booked there fills the one place.
    $other = acceptPending($therapist, $location, '70 222 333', 'Sara Aoun', ['date' => PROPOSE_DATE, 'startTime' => PROPOSE_TIME, 'verified' => true]);
    expect(app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($other->id))->status)->toBe(AcceptBookingRequestResult::ACCEPTED)
        ->and(propose($request)->status)->toBe(R::SLOT_UNAVAILABLE);

    // The patient's own visit at another time of that day, seen through their file.
    $patient = Patient::query()->findOrFail($other->refresh()->patient_id);
    $request->forceFill(['patient_id' => $patient->id])->save();
    AppointmentSchedule::query()->where('patient_id', $patient->id)->update(['time' => '15:00', 'therapist_location_id' => null, 'location_type' => 'private']);

    expect(propose($request, PROPOSE_DATE, '15:00')->status)->toBeIn([R::SLOT_UNAVAILABLE, R::NOT_ALLOWED]);
});

/** @return OtpRecordingChannel messaging switched on, recording what would be sent */
function proposalMessaging(): OtpRecordingChannel
{
    config()->set('booking.patient_updates', true);
    app(AdminSettingService::class)->getOrCreate()->update(['whatsapp_reminders_enabled' => true]);
    $channel = new OtpRecordingChannel;
    app()->instance(IMessageChannel::class, $channel);

    return $channel;
}

/** @return list<object> the booking_time_proposed messages recorded */
function proposalSent(OtpRecordingChannel $channel): array
{
    return array_values(array_filter($channel->sent, fn ($m): bool => $m->template?->template->metaName() === 'booking_time_proposed'));
}

it('sends one booking_time_proposed with name, new date and time, therapist and location, and never twice', function (): void {
    [$therapist, , $request] = proposalSetUp();
    $channel = proposalMessaging();

    propose($request);
    $sent = proposalSent($channel);

    expect($sent)->toHaveCount(1);
    $body = $sent[0]->template->bodyParameters;

    expect($body)->toHaveCount(10)
        ->and($body[1])->toBe('Nov 5, 2026')
        ->and($body[2])->toBe('11:30 AM')
        ->and($body[6])->toContain('تشرين الثاني')
        ->and($sent[0]->template->buttonParameters[0])->toBe(app(BookingTokenService::class)->forRequest((string) $request->uuid))
        ->and($request->refresh()->proposal_sent_at)->not->toBeNull();

    // The same job run again (a retry after the send worked) sends nothing.
    (new SendBookingPatientMessageJob($request->id, 'time_proposed', null, 'Rami', PROPOSE_DATE, PROPOSE_TIME, $request->therapist_location_id))
        ->handle($channel, app(BookingPatientMessageBuilder::class), app(AdminSettingService::class));

    expect(proposalSent($channel))->toHaveCount(1);
});

it('emails and notifies the therapist when the patient confirms, and notifies on decline and expiry', function (): void {
    Mail::fake();
    [$therapist, $location, $request] = proposalSetUp();
    propose($request);
    answer($request, true);

    Mail::assertQueued(BookingConfirmedMail::class, 1);
    expect(Notification::query()->where('to_user_id', $therapist->id)->where('message', 'like', '%confirmed the time you proposed%')->count())->toBe(1);

    $declined = acceptPending($therapist, $location, '70 222 333', 'Sara Aoun', ['verified' => true, 'startTime' => '14:00']);
    propose($declined, PROPOSE_DATE, '15:00');
    answer($declined, false);

    $expired = acceptPending($therapist, $location, '70 333 444', 'Jad Haddad', ['verified' => true, 'startTime' => '16:00']);
    propose($expired, PROPOSE_DATE, '17:00');
    test()->travel(13)->hours();
    app(ExpireBookingRequestsAction::class)->execute();

    expect(Notification::query()->where('message', 'like', '%declined the time you proposed%')->count())->toBe(1)
        ->and(Notification::query()->where('message', 'like', '%did not answer the time you proposed%')->count())->toBe(1);
});

it('shows the request as waiting on the sheet and held on the calendar', function (): void {
    [$therapist, , $request] = proposalSetUp();
    $sheet = app(BookingRequestSheetService::class);

    expect($sheet->rows($therapist->id)[0]['canPropose'])->toBeTrue();

    propose($request);
    $row = $sheet->rows($therapist->id)[0];

    expect($row['proposal']['timeLabel'])->toBe('Thu, Nov 5 · 11:30 AM')
        ->and($row['proposal']['sent'])->toBeTrue()
        ->and(rawurldecode((string) $row['proposal']['whatsAppUrl']))->toContain('/booking/'.app(BookingTokenService::class)->forRequest((string) $request->uuid))
        ->and($row['canAccept'])->toBeFalse()
        ->and($row['canPropose'])->toBeTrue();

    $events = app(AppointmentCalendarFeed::class)->events($therapist->id, '2026-11-01', '2026-11-30', 'all', 'all', 'all', null, null);
    $held = collect($events)->firstWhere('extendedProps.pending_request', true);

    expect($held['title'])->toBe('Held for Rami Khoury')
        ->and($held['start'])->toStartWith(PROPOSE_DATE.'T11:30')
        ->and($held['extendedProps']['held'])->toBeTrue()
        ->and(collect($events)->where('extendedProps.pending_request', true))->toHaveCount(1);
});

it('lists a held time, and not the released one, when the therapist blocks that day', function (): void {
    [$therapist, , $request] = proposalSetUp();
    propose($request);
    $impact = fn (string $date): array => app(BookingBlockImpactService::class)->preview($therapist, new CreateBookingBlockData(CreateBookingBlockData::KIND_FULL_DAY, $date, $date, null, null, null, null))['requests'];

    expect($impact(PROPOSE_DATE))->toHaveCount(1)
        ->and($impact(PROPOSE_DATE)[0]['time'])->toBe(PROPOSE_TIME)
        ->and($impact('2026-11-04'))->toBe([]);
});

function proposalUrl(BookingRequest $request, string $action): string
{
    return '/api/physio/booking-requests/'.rawurlencode(EncryptedId::encode((int) $request->id)).'/'.$action;
}

it('offers times and takes a proposal and its withdrawal over the therapist API', function (): void {
    [, , $request] = proposalSetUp();

    $times = test()->getJson(proposalUrl($request, 'times'))->assertOk()->json('data');

    expect($times['date'])->toBe('2026-11-04')
        ->and(array_column($times['slots'], 'value'))->not->toContain('10:00');

    test()->postJson(proposalUrl($request, 'propose'), ['date' => PROPOSE_DATE, 'time' => PROPOSE_TIME])->assertOk()->assertJsonPath('data.result', 'proposed');
    // A new edit replaces the time; the same time again is accepted without a second message.
    test()->postJson(proposalUrl($request, 'propose'), ['date' => PROPOSE_DATE, 'time' => '14:00'])->assertOk();
    test()->postJson(proposalUrl($request, 'withdraw-proposal'))->assertOk()->assertJsonPath('data.result', 'withdrawn');

    expect($request->refresh()->status)->toBe(Status::Pending);
});

it('offers times for a waiting request, without the time already proposed', function (): void {
    [, , $request] = proposalSetUp();
    propose($request);

    $asked = test()->getJson(proposalUrl($request, 'times'))->assertOk()->json('data');
    $proposed = test()->getJson(proposalUrl($request, 'times').'?date='.PROPOSE_DATE)->assertOk()->json('data');

    expect($asked['date'])->toBe('2026-11-04')
        ->and(array_column($asked['slots'], 'value'))->toContain('10:00')
        ->and(array_column($proposed['slots'], 'value'))->not->toContain(PROPOSE_TIME);

    $request->forceFill(['status' => Status::Rejected->value])->save();
    test()->getJson(proposalUrl($request, 'times'))->assertUnprocessable();
});

it('validates the proposed day and time before touching the request', function (): void {
    [, , $request] = proposalSetUp();

    test()->postJson(proposalUrl($request, 'propose'), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['date', 'time']);
    test()->postJson(proposalUrl($request, 'propose'), ['date' => '05/11/2026', 'time' => '11:30 AM'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['date', 'time']);

    expect($request->refresh()->status)->toBe(Status::Pending)
        ->and($request->proposal_version)->toBe(0);
});

it('refuses another therapist on every proposal endpoint', function (): void {
    [, , $request] = proposalSetUp();
    propose($request);
    [$other] = createRequestSetUp();
    test()->actingAs($other);

    test()->getJson(proposalUrl($request, 'times'))->assertUnprocessable();
    test()->postJson(proposalUrl($request, 'propose'), ['date' => PROPOSE_DATE, 'time' => '14:00'])->assertUnprocessable();
    test()->postJson(proposalUrl($request, 'withdraw-proposal'))->assertUnprocessable();
    test()->postJson(proposalUrl($request, 'send-proposal-now'))->assertUnprocessable();

    expect($request->refresh()->status)->toBe(Status::TimeProposed);
});

/** The manage page as the patient sees it: signed out. */
function proposalPage(BookingRequest $request, array $headers = []): TestResponse
{
    auth()->logout();

    return test()->withHeaders($headers)->getJson('/booking/'.app(BookingTokenService::class)->forRequest((string) $request->uuid));
}

function proposalPost(BookingRequest $request, string $answer, ?int $version = null): TestResponse
{
    auth()->logout();

    return test()->post('/booking/'.app(BookingTokenService::class)->forRequest((string) $request->uuid).'/proposal/'.$answer, ['version' => $version ?? (int) $request->refresh()->proposals_sent]);
}

it('lets a signed out patient confirm from the manage link, noindex, with no raw IP kept', function (): void {
    [, , $request] = proposalSetUp();
    propose($request);

    $page = proposalPage($request)->assertOk()->assertHeader('X-Robots-Tag');

    expect($page->getContent())->toContain('time_proposed', '11:30 AM', '10:00 AM', 'answerProposal');

    proposalPost($request, 'confirm')->assertRedirect()->assertSessionHas('manage_notice', 'proposal_confirmed');
    proposalPost($request, 'confirm')->assertSessionHas('manage_notice', 'proposal_confirmed');

    expect($request->refresh()->status)->toBe(Status::Accepted)
        ->and(AppointmentSchedule::query()->count())->toBe(1)
        ->and(AuditLog::query()->whereIn('action', ['booking_request.accepted', 'booking_request.proposal_confirmed'])->where('ip_address', '127.0.0.1')->count())->toBe(0);
});

it('shows the slot as gone, the proposal as withdrawn, expired and declined', function (): void {
    [$therapist, $location, $request] = proposalSetUp();
    propose($request);
    proposalBlock($therapist->id);

    expect(proposalPage($request)->getContent())->toContain('"slotGone":true');
    proposalPost($request, 'confirm')->assertSessionHas('manage_notice', 'proposal_slot_gone');

    test()->actingAs($therapist);
    app(WithdrawTimeProposalAction::class)->execute($request->id);

    // Twice: the first load still carries the notice of the answer above.
    proposalPage($request);
    expect(proposalPage($request)->getContent())->toContain('"notice":"proposal_withdrawn"');
    proposalPost($request, 'decline')->assertSessionHas('manage_notice', 'proposal_answered');

    BookingBlock::query()->delete();
    test()->actingAs($therapist);
    $late = acceptPending($therapist, $location, '70 222 333', 'Sara Aoun', ['verified' => true, 'startTime' => '14:00']);
    propose($late, PROPOSE_DATE, '15:00');
    $no = acceptPending($therapist, $location, '70 333 444', 'Jad Haddad', ['verified' => true, 'startTime' => '16:00']);
    propose($no, PROPOSE_DATE, '17:00');
    proposalPost($no, 'decline')->assertSessionHas('manage_notice', 'proposal_declined');
    test()->travel(13)->hours();

    expect(proposalPage($late)->getContent())->toContain('"state":"rejected"')
        ->and(proposalPage($no)->getContent())->toContain('"state":"declined"');
});

it('answers in Arabic on the manage page', function (): void {
    [, , $request] = proposalSetUp();
    propose($request);
    app()->setLocale('ar');

    expect(__('booking.manage.status_time_proposed'))->toBe('اقترحت العيادة موعداً آخر');

    proposalPage($request, ['Accept-Language' => 'ar'])->assertOk();
});

it('S28 sends no WhatsApp to the patient when the patient confirms a proposed time', function (bool $updates): void {
    [, , $request] = proposalSetUp();
    config()->set('booking.patient_updates', $updates);
    propose($request);
    Queue::fake();

    expect(answer($request, true)->status)->toBe(R::CONFIRMED);

    Queue::assertNotPushed(SendBookingPatientMessageJob::class);
    Queue::assertNotPushed(SendBookingConfirmedWhatsAppJob::class);
    // The therapist is told (in-app and email, queued); the patient is not.
    Queue::assertPushed(NotifyTherapistOfBookingRequestJob::class, fn ($job) => $job->notice === 'proposalAccepted');
})->with([[false], [true]]);

// ─── Debounce, drafts and the message limit (S17 to S27) ───────────────────────────────────

/** @return list<object> every message that would reach the patient */
function proposalMessages(OtpRecordingChannel $channel): array
{
    return proposalSent($channel);
}

it('S17 proposes once and sends one message after the delay, not before', function (): void {
    [, , $request] = proposalSetUp();
    $channel = proposalMessaging();

    expect(proposeDraft($request)->status)->toBe(R::PROPOSED);
    $request->refresh();

    expect($request->status)->toBe(Status::TimeProposed)
        ->and($request->proposal_dispatch_at->equalTo(now()->addMinutes(3)))->toBeTrue();

    // Not yet due: the job does nothing.
    runProposalSend($request);
    expect(proposalMessages($channel))->toHaveCount(0);

    test()->travel(3)->minutes();
    runProposalSend($request);
    runProposalSend($request);

    $request->refresh();
    expect(proposalMessages($channel))->toHaveCount(1)
        ->and($request->proposals_sent)->toBe(1)
        ->and($request->proposal_dispatch_at)->toBeNull()
        ->and($request->proposal_sent_at)->not->toBeNull()
        ->and($request->sent_proposed_date->toDateString())->toBe(PROPOSE_DATE)
        ->and($request->expires_at->equalTo(now()->addHours(12)))->toBeTrue();
});

it('S17 queues the send on the whatsapp queue, delayed to the draft time, carrying the version', function (): void {
    [, , $request] = proposalSetUp();
    Queue::fake();

    proposeDraft($request);

    Queue::assertPushed(SendBookingTimeProposalJob::class, fn ($job) => $job->version === 1
        && $job->bookingRequestId === $request->id
        && $job->queue === 'whatsapp'
        && $job->delay?->equalTo($request->refresh()->proposal_dispatch_at));
});

it('S18 sends one message with the final time after four edits in a minute', function (): void {
    [, , $request] = proposalSetUp();
    $channel = proposalMessaging();

    foreach (['12:00', '13:00', '14:00', '15:00'] as $time) {
        expect(proposeDraft($request, PROPOSE_DATE, $time)->status)->toBe(R::PROPOSED);
        $stale = (int) $request->refresh()->proposal_version;
        test()->travel(15)->seconds();
    }

    // The jobs of the first three edits wake up and find a newer version.
    foreach ([1, 2, 3] as $version) {
        test()->travelTo(now()->addMinutes(3));
        app(SendBookingTimeProposalAction::class)->execute($request->id, $version);
    }

    expect(proposalMessages($channel))->toHaveCount(0);

    app(SendBookingTimeProposalAction::class)->execute($request->id, 4);
    $sent = proposalMessages($channel);

    expect($sent)->toHaveCount(1)
        ->and($sent[0]->template->bodyParameters[2])->toContain('3:00 PM')
        ->and($request->refresh()->proposals_sent)->toBe(1)
        ->and($stale)->toBe(4);
});

it('S19 sends nothing and returns to pending when edited back to the time asked for', function (): void {
    [, , $request] = proposalSetUp();
    $channel = proposalMessaging();

    proposeDraft($request);
    $result = proposeDraft($request, '2026-11-04', '10:00');
    test()->travel(5)->minutes();
    runProposalSend($request);

    $request->refresh();
    expect($result->status)->toBe(R::WITHDRAWN)
        ->and($request->status)->toBe(Status::Pending)
        ->and($request->proposal_dispatch_at)->toBeNull()
        ->and($request->proposals_sent)->toBe(0)
        ->and($request->original_slot_lost)->toBeFalse()
        ->and(proposalMessages($channel))->toHaveCount(0);
});

it('S20 send now sends at once, once', function (): void {
    [, , $request] = proposalSetUp();
    $channel = proposalMessaging();

    proposeDraft($request);

    expect(app(SendTimeProposalNowAction::class)->execute($request->id)->status)->toBe(R::SENT)
        ->and(proposalMessages($channel))->toHaveCount(1)
        ->and($request->refresh()->proposals_sent)->toBe(1)
        // Nothing left to send: a second click and the delayed job both do nothing.
        ->and(app(SendTimeProposalNowAction::class)->execute($request->id)->status)->toBe(R::ALREADY_HANDLED);

    test()->travel(5)->minutes();
    runProposalSend($request);

    expect(proposalMessages($channel))->toHaveCount(1);
});

it('S21 sends nothing when the draft is cancelled before the delay ends', function (): void {
    [$therapist, $location, $request] = proposalSetUp();
    $channel = proposalMessaging();

    proposeDraft($request);
    $version = (int) $request->refresh()->proposal_version;

    expect(app(WithdrawTimeProposalAction::class)->execute($request->id)->status)->toBe(R::WITHDRAWN);
    test()->travel(5)->minutes();
    app(SendBookingTimeProposalAction::class)->execute($request->id, $version);

    expect(proposalMessages($channel))->toHaveCount(0)
        ->and($request->refresh()->status)->toBe(Status::Pending)
        ->and($request->proposals_sent)->toBe(0)
        ->and(slotFree($therapist, $location, PROPOSE_DATE, PROPOSE_TIME))->toBeTrue();
});

it('S22 does not send a time that went before the message, drops the draft and tells the therapist', function (string $how): void {
    Mail::fake();
    [$therapist, $location, $request] = proposalSetUp();
    $channel = proposalMessaging();

    proposeDraft($request);

    if ($how === 'time off') {
        proposalBlock($therapist->id);
    } else {
        // A manual appointment of the therapist's own at that time.
        BookingBlock::factory()->create(['therapist_id' => $therapist->id, 'therapist_location_id' => $location->id, 'start_date' => PROPOSE_DATE, 'end_date' => PROPOSE_DATE, 'start_time' => '11:00', 'end_time' => '12:30']);
    }

    test()->travel(3)->minutes();
    runProposalSend($request);

    $request->refresh();
    expect(proposalMessages($channel))->toHaveCount(0)
        ->and($request->status)->toBe(Status::Pending)
        ->and($request->proposal_dispatch_at)->toBeNull()
        ->and($request->proposals_sent)->toBe(0)
        ->and(Notification::query()->where('to_user_id', $therapist->id)->where('title', 'like', '%no longer free%')->count())->toBe(1);

    Mail::assertQueued(BookingProposalNotSentMail::class, 1);
})->with(['time off', 'block over the time']);

it('S23 refuses a third proposal message', function (): void {
    [, , $request] = proposalSetUp();

    expect(propose($request, PROPOSE_DATE, '12:00')->status)->toBe(R::PROPOSED)
        ->and(propose($request, PROPOSE_DATE, '13:00')->status)->toBe(R::PROPOSED)
        ->and($request->refresh()->proposals_sent)->toBe(2);

    $third = proposeDraft($request, PROPOSE_DATE, '14:00');

    expect($third->status)->toBe(R::LIMIT_REACHED)
        ->and($third->message)->toContain('2 proposals')
        ->and($request->refresh()->heldTime())->toBe('13:00')
        ->and($request->proposal_dispatch_at)->toBeNull();
});

it('S24 does not count a replaced draft toward the limit', function (): void {
    [, , $request] = proposalSetUp();
    $channel = proposalMessaging();

    foreach (['12:00', '13:00', '14:00'] as $time) {
        proposeDraft($request, PROPOSE_DATE, $time);
    }
    test()->travel(3)->minutes();
    runProposalSend($request);

    expect($request->refresh()->proposals_sent)->toBe(1)
        ->and(proposalMessages($channel))->toHaveCount(1)
        // One more is still allowed.
        ->and(propose($request, PROPOSE_DATE, '15:00')->status)->toBe(R::PROPOSED)
        ->and($request->refresh()->proposals_sent)->toBe(2);
});

it('S25 sends a new message after a received proposal only when the final time differs, and counts it', function (): void {
    [, , $request] = proposalSetUp();
    $channel = proposalMessaging();

    propose($request, PROPOSE_DATE, '12:00');
    expect(proposalMessages($channel))->toHaveCount(1);

    // Edited, then changed back to the time the patient has: nothing new, still one message.
    proposeDraft($request, PROPOSE_DATE, '13:00');
    expect($request->refresh()->proposal_dispatch_at)->not->toBeNull();
    $back = proposeDraft($request, PROPOSE_DATE, '12:00');
    test()->travel(5)->minutes();
    runProposalSend($request);

    $request->refresh();
    expect($back->status)->toBe(R::PROPOSED)
        ->and($request->proposal_dispatch_at)->toBeNull()
        ->and($request->heldTime())->toBe('12:00')
        ->and($request->proposals_sent)->toBe(1)
        ->and(proposalMessages($channel))->toHaveCount(1);

    // A different final time is a second message and counts.
    propose($request, PROPOSE_DATE, '14:00');

    expect(proposalMessages($channel))->toHaveCount(2)
        ->and($request->refresh()->proposals_sent)->toBe(2);
});

it('S26 does not propose another time to a returning patient', function (): void {
    [, , $request] = proposalSetUp();
    $request->forceFill(['patient_type' => BookingPatientType::Returning->value])->save();

    expect(proposeDraft($request)->status)->toBe(R::NOT_ALLOWED)
        ->and($request->refresh()->status)->toBe(Status::Pending);
});

it('S27 refuses another therapist\'s request on every proposal action', function (): void {
    [, , $request] = proposalSetUp();
    propose($request);
    test()->actingAs(createRequestSetUp()[0]);

    expect(proposeDraft($request, PROPOSE_DATE, '14:00')->status)->toBe(R::ALREADY_HANDLED)
        ->and(app(SendTimeProposalNowAction::class)->execute($request->id)->status)->toBe(R::ALREADY_HANDLED)
        ->and(app(WithdrawTimeProposalAction::class)->execute($request->id)->status)->toBe(R::ALREADY_HANDLED)
        ->and($request->refresh()->heldTime())->toBe(PROPOSE_TIME);
});

// ─── The patient answers, and the therapist takes it back (S29 to S41) ─────────────────────

it('S29 confirms a double click once', function (): void {
    [, , $request] = proposalSetUp();
    propose($request);
    $version = (int) $request->refresh()->proposals_sent;

    expect(answer($request, true, $version)->status)->toBe(R::CONFIRMED)
        ->and(answer($request, true, $version)->status)->toBe(R::CONFIRMED)
        ->and(AppointmentSchedule::query()->count())->toBe(1);
});

it('S30 refuses to confirm after the proposal expired', function (): void {
    [, , $request] = proposalSetUp();
    propose($request);
    test()->travel(13)->hours();

    expect(answer($request, true)->status)->toBe(R::EXPIRED)
        ->and(AppointmentSchedule::query()->count())->toBe(0);
});

it('S31 refuses to confirm or decline after the therapist withdrew', function (): void {
    [, , $request] = proposalSetUp();
    propose($request);
    $version = (int) $request->refresh()->proposals_sent;
    app(WithdrawTimeProposalAction::class)->execute($request->id);

    expect(answer($request, true, $version)->status)->toBe(R::ALREADY_HANDLED)
        ->and(answer($request, false, $version)->status)->toBe(R::ALREADY_HANDLED)
        ->and(AppointmentSchedule::query()->count())->toBe(0)
        ->and($request->refresh()->status)->toBe(Status::Pending);
});

it('S32 holds the proposed time against a competing booking, and refuses a confirm that lost it', function (): void {
    [$therapist, $location, $request] = proposalSetUp();
    propose($request);

    // The hold: another patient cannot take the proposed time.
    expect(slotFree($therapist, $location, PROPOSE_DATE, PROPOSE_TIME))->toBeFalse();

    // The failure path: the therapist's time off lands on it; the confirm is refused and nothing is booked.
    proposalBlock($therapist->id);

    expect(answer($request, true)->status)->toBe(R::SLOT_UNAVAILABLE)
        ->and($request->refresh()->status)->toBe(Status::TimeProposed)
        ->and(AppointmentSchedule::query()->count())->toBe(0);
});

it('S32 gives a closed reason, not slot gone, when the subscription is locked out', function (): void {
    [$therapist, , $request] = proposalSetUp();
    propose($request);
    // Subscription ended long ago: past the grace days, the account is read only.
    $therapist->therapistProfile()->update(['subscription_ends_at' => now()->subDays(30)]);

    expect(answer($request, true)->status)->toBe(R::CLOSED)
        ->and(AppointmentSchedule::query()->count())->toBe(0);
});

it('S33 frees the slot and tells the therapist when the patient declines', function (): void {
    [$therapist, $location, $request] = proposalSetUp();
    propose($request);
    Queue::fake();

    expect(answer($request, false)->status)->toBe(R::DECLINED)
        ->and(slotFree($therapist, $location, PROPOSE_DATE, PROPOSE_TIME))->toBeTrue();

    Queue::assertPushed(NotifyTherapistOfBookingRequestJob::class, fn ($job) => $job->notice === 'proposalDeclined');
});

it('S34 lets the unanswered proposal expire, frees the slot and tells the therapist', function (): void {
    [$therapist, $location, $request] = proposalSetUp();
    propose($request);
    test()->travel(13)->hours();
    app(ExpireBookingRequestsAction::class)->execute();

    expect($request->refresh()->status)->toBe(Status::Expired)
        ->and(slotFree($therapist, $location, PROPOSE_DATE, PROPOSE_TIME))->toBeTrue()
        ->and(Notification::query()->where('to_user_id', $therapist->id)->where('message', 'like', '%did not answer the time you proposed%')->count())->toBe(1);
});

it('S35 lets the patient cancel the request while a proposal is open', function (): void {
    [$therapist, $location, $request] = proposalSetUp();
    propose($request);

    $page = proposalPage($request)->assertOk();
    expect($page->getContent())->toContain('"canCancelRequest":true');

    test()->post('/booking/'.app(BookingTokenService::class)->forRequest((string) $request->uuid).'/cancel/request')->assertRedirect();

    expect($request->refresh()->status)->toBe(Status::CancelledByPatient)
        ->and(slotFree($therapist, $location, PROPOSE_DATE, PROPOSE_TIME))->toBeTrue();
});

it('S36 refuses an answer that carries an old proposal version', function (): void {
    [, , $request] = proposalSetUp();
    propose($request, PROPOSE_DATE, '12:00');
    $old = (int) $request->refresh()->proposals_sent;
    propose($request, PROPOSE_DATE, '14:00');

    expect(answer($request, true, $old)->status)->toBe(R::ALREADY_HANDLED)
        ->and($request->refresh()->status)->toBe(Status::TimeProposed);

    proposalPost($request, 'confirm', $old)->assertSessionHas('manage_notice', 'proposal_answered');
    expect(AppointmentSchedule::query()->count())->toBe(0)
        // No version at all is the same as an old one.
        ->and(app(AnswerTimeProposalAction::class)->execute(app(BookingTokenService::class)->forRequest((string) $request->uuid), true)->status)->toBe(R::ALREADY_HANDLED);

    expect(answer($request, true)->status)->toBe(R::CONFIRMED);
});

it('S36 shows a replaced proposal as withdrawn until the new message is sent, and valid again if changed back', function (): void {
    [$therapist, , $request] = proposalSetUp();
    propose($request, PROPOSE_DATE, '12:00');
    $version = (int) $request->refresh()->proposals_sent;

    proposeDraft($request, PROPOSE_DATE, '14:00');
    $page = proposalPage($request)->getContent();
    test()->actingAs($therapist);

    expect($page)->toContain('"notice":"proposal_withdrawn"')
        ->and(answer($request, true, $version)->status)->toBe(R::ALREADY_HANDLED);

    proposeDraft($request, PROPOSE_DATE, '12:00');

    expect(answer($request, true, $version)->status)->toBe(R::CONFIRMED);
});

it('S38 puts a cancelled proposal back to pending and holds the time asked for again', function (): void {
    [$therapist, $location, $request] = proposalSetUp();
    $channel = proposalMessaging();
    propose($request);
    $sentBefore = count(proposalMessages($channel));

    app(WithdrawTimeProposalAction::class)->execute($request->id);

    expect($request->refresh()->status)->toBe(Status::Pending)
        ->and($request->original_slot_lost)->toBeFalse()
        ->and(slotFree($therapist, $location, '2026-11-04', '10:00'))->toBeFalse()
        ->and(count(proposalMessages($channel)))->toBe($sentBefore)
        ->and(app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id))->status)->toBe(AcceptBookingRequestResult::ACCEPTED);
});

it('S39 blocks accept with its own reason when the time asked for was taken, and still rejects', function (): void {
    [$therapist, $location, $request] = proposalSetUp();
    propose($request);
    acceptPending($therapist, $location, '70 222 333', 'Sara Aoun', ['verified' => true]);
    app(WithdrawTimeProposalAction::class)->execute($request->id);

    $result = app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id));
    $row = collect(app(BookingRequestSheetService::class)->rows($therapist->id))->firstWhere('id', $request->id);

    expect($request->refresh()->original_slot_lost)->toBeTrue()
        ->and($result->status)->toBe(AcceptBookingRequestResult::ORIGINAL_SLOT_LOST)
        ->and($result->message)->toContain('asked for was taken')
        ->and($row['canAccept'])->toBeFalse()
        ->and($row['acceptBlockedReason'])->toBe('original_slot_lost')
        ->and($row['canPropose'])->toBeTrue();

    app(RejectBookingRequestAction::class)->execute(new RejectBookingRequestData([$request->id], 'time_unavailable'));

    expect($request->refresh()->status)->toBe(Status::Rejected);
});

it('S40 shows a proposal cancelled after it was sent as withdrawn on the old link', function (): void {
    [, , $request] = proposalSetUp();
    propose($request);
    $version = (int) $request->refresh()->proposals_sent;
    app(WithdrawTimeProposalAction::class)->execute($request->id);

    proposalPage($request);

    expect(proposalPage($request)->getContent())->toContain('"notice":"proposal_withdrawn"')
        ->and(answer($request, true, $version)->status)->toBe(R::ALREADY_HANDLED)
        ->and(answer($request, false, $version)->status)->toBe(R::ALREADY_HANDLED);
});

it('S41 rejects directly from a proposal and drops the draft', function (): void {
    [$therapist, $location, $request] = proposalSetUp();
    $channel = proposalMessaging();
    proposeDraft($request);

    app(RejectBookingRequestAction::class)->execute(new RejectBookingRequestData([$request->id], 'time_unavailable'));
    test()->travel(5)->minutes();
    runProposalSend($request);

    expect($request->refresh()->status)->toBe(Status::Rejected)
        ->and(proposalMessages($channel))->toHaveCount(0)
        ->and(slotFree($therapist, $location, PROPOSE_DATE, PROPOSE_TIME))->toBeTrue();
});

it('refuses to accept a request that is waiting on a proposal', function (): void {
    [, , $request] = proposalSetUp();
    propose($request);

    expect(app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id))->status)->toBe(AcceptBookingRequestResult::ALREADY_HANDLED)
        ->and($request->refresh()->status)->toBe(Status::TimeProposed);
});

it('exposes the proposal state on the sheet payload', function (): void {
    [$therapist, , $request] = proposalSetUp();
    $sheet = app(BookingRequestSheetService::class);
    $rowFor = fn () => collect($sheet->rows($therapist->id))->firstWhere('id', $request->id);

    $pending = $rowFor();
    expect($pending['canAccept'])->toBeTrue()
        ->and($pending['acceptBlockedReason'])->toBeNull()
        ->and($pending['canPropose'])->toBeTrue()
        ->and($pending['proposalsSent'])->toBe(0)
        ->and($pending['proposalsMax'])->toBe(2)
        ->and($pending['proposalLimitReached'])->toBeFalse()
        ->and($pending['proposal'])->toBeNull();

    proposeDraft($request);
    $draft = $rowFor();

    expect($draft['proposal']['dispatchAt'])->toBe($request->refresh()->proposal_dispatch_at->toIso8601String())
        ->and($draft['proposal']['sentAt'])->toBeNull()
        ->and($draft['proposal']['sent'])->toBeFalse()
        ->and($draft['proposal']['canSendNow'])->toBeTrue()
        ->and($draft['proposal']['canCancel'])->toBeTrue()
        ->and($draft['proposal']['expiresAt'])->not->toBeNull()
        ->and($draft['canAccept'])->toBeFalse();

    test()->travel(3)->minutes();
    runProposalSend($request);
    $sent = $rowFor();

    expect($sent['proposal']['dispatchAt'])->toBeNull()
        ->and($sent['proposal']['sentAt'])->not->toBeNull()
        ->and($sent['proposal']['sent'])->toBeTrue()
        ->and($sent['proposal']['canSendNow'])->toBeFalse()
        ->and($sent['proposalsSent'])->toBe(1);

    propose($request, PROPOSE_DATE, '14:00');
    $limit = $rowFor();

    expect($limit['proposalLimitReached'])->toBeTrue()
        ->and($limit['canPropose'])->toBeFalse()
        ->and($limit['proposalLimitText'])->toContain('Limit reached');
});

it('S22 a manual appointment that takes the proposed time before the send blocks the send, tells the therapist, back to pending', function (): void {
    Mail::fake();
    [$therapist, $location, $request] = proposalSetUp();
    $channel = proposalMessaging();

    proposeDraft($request);
    AppointmentSchedule::factory()->create(['therapist_id' => $therapist->id, 'therapist_location_id' => $location->id, 'date' => PROPOSE_DATE, 'time' => PROPOSE_TIME.':00', 'duration' => 60, 'status' => 'scheduled', 'location_type' => 'clinic']);

    test()->travel(3)->minutes();
    runProposalSend($request);

    $request->refresh();
    expect(proposalSent($channel))->toHaveCount(0)
        ->and($request->status)->toBe(Status::Pending)
        ->and($request->proposal_dispatch_at)->toBeNull()
        ->and($request->proposals_sent)->toBe(0)
        ->and(Notification::query()->where('to_user_id', $therapist->id)->where('title', 'like', '%no longer free%')->count())->toBe(1);
    Mail::assertQueued(BookingProposalNotSentMail::class, 1);
});

it('S55 a lost send job is sent once by the catch-up sweep, and a second sweep sends nothing more', function (): void {
    [, , $request] = proposalSetUp();
    $channel = proposalMessaging();
    config()->set('booking.proposal_send_catchup_minutes', 2);

    // The delayed job ran too early on the sync queue and did nothing: as if it never ran at its time.
    proposeDraft($request);

    $sweep = app(CatchUpOverdueTimeProposalsAction::class);

    test()->travel(4)->minutes();
    expect($sweep->execute())->toBe(0);

    test()->travel(2)->minutes();
    expect($sweep->execute())->toBe(1)
        ->and(proposalSent($channel))->toHaveCount(1)
        ->and($request->refresh()->proposal_dispatch_at)->toBeNull();

    expect($sweep->execute())->toBe(0)
        ->and(proposalSent($channel))->toHaveCount(1);
});

it('the catch-up sweep leaves a draft that is not overdue yet alone', function (): void {
    [, , $request] = proposalSetUp();
    proposeDraft($request);
    Queue::fake();
    test()->travel((int) config('booking.proposal_send_delay_minutes') + 1)->minutes();

    expect(app(CatchUpOverdueTimeProposalsAction::class)->execute())->toBe(0);
    Queue::assertNothingPushed();
});

it('recently booked follows booking.recently_booked_limit and recently_booked_days', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $sheet = app(BookingRequestSheetService::class);

    foreach (['71 111 111', '71 222 222', '71 333 333'] as $i => $phone) {
        $patient = createRequestPatient($therapist, $phone, 'P'.$i);
        createRequestPhone($therapist, $phone, otpVerified: true);
        createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'bookingCode' => bookingCodeFor($patient), 'fullName' => null, 'startTime' => sprintf('%02d:00', 9 + $i)]);
    }

    expect($sheet->recentlyBooked($therapist->id))->toHaveCount(3);

    config()->set('booking.recently_booked_limit', 2);
    expect($sheet->recentlyBooked($therapist->id))->toHaveCount(2);

    config()->set('booking.recently_booked_limit', 10);
    test()->travel(2)->days();
    config()->set('booking.recently_booked_days', 1);
    expect($sheet->recentlyBooked($therapist->id))->toHaveCount(0);
});
