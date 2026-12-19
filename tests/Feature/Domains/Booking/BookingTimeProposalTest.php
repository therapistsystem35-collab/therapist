<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\Actions\AnswerTimeProposalAction;
use App\Domains\Booking\Actions\ExpireBookingRequestsAction;
use App\Domains\Booking\Actions\ProposeBookingTimeAction;
use App\Domains\Booking\Actions\RejectBookingRequestAction;
use App\Domains\Booking\Actions\WithdrawTimeProposalAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\AcceptBookingRequestResult;
use App\Domains\Booking\DTO\RejectBookingRequestData;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\DTO\TimeProposalResult as R;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus as Status;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingTokenService;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Mail;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Booking\Services\BookingRequestSheetService;
use App\Domains\Booking\Services\BookingBlockImpactService;
use App\Domains\Booking\Presentation\AppointmentCalendarFeed;
use App\Domains\Booking\Mail\BookingConfirmedMail;
use App\Domains\Booking\Jobs\SendBookingPatientMessageJob;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Core\Support\EncryptedId;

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

function propose(BookingRequest $request, string $date = PROPOSE_DATE, string $time = PROPOSE_TIME): R
{
    return app(ProposeBookingTimeAction::class)->execute($request->id, $date, $time);
}

function answer(BookingRequest $request, bool $confirm): R
{
    return app(AnswerTimeProposalAction::class)->execute(app(BookingTokenService::class)->forRequest((string) $request->uuid), $confirm);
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

    expect($request->refresh()->expires_at->equalTo(now()->addHours(5)))->toBeTrue();
});

it('refuses a second proposal, also after withdrawing the first', function (): void {
    [, , $request] = proposalSetUp();
    propose($request);

    expect(propose($request, PROPOSE_DATE, '14:00')->status)->toBe(R::ALREADY_PROPOSED);

    app(WithdrawTimeProposalAction::class)->execute($request->id);

    expect(propose($request, PROPOSE_DATE, '14:00')->status)->toBe(R::ALREADY_PROPOSED);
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

    expect(app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id))->status)->toBe(AcceptBookingRequestResult::SLOT_FULL);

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

it('sends one booking_time_proposed with therapist, old time and new time, and never twice', function (): void {
    [$therapist, , $request] = proposalSetUp();
    $channel = proposalMessaging();

    propose($request);
    $sent = proposalSent($channel);

    expect($sent)->toHaveCount(1);
    $body = $sent[0]->template->bodyParameters;

    expect($body)->toHaveCount(6)
        ->and($body[1])->toBe('Nov 4, 2026, 10:00 AM')
        ->and($body[2])->toBe('Nov 5, 2026, 11:30 AM')
        ->and($body[4])->toContain('تشرين الثاني')
        ->and($sent[0]->template->buttonParameters[0])->toBe(app(BookingTokenService::class)->forRequest((string) $request->uuid))
        ->and($request->refresh()->proposal_sent_at)->not->toBeNull();

    // The same job run again (a retry after the send worked) sends nothing.
    (new SendBookingPatientMessageJob($request->id, 'time_proposed', null, 'Rami', PROPOSE_DATE, PROPOSE_TIME, $request->therapist_location_id))
        ->handle($channel, app(\App\Domains\Booking\Services\BookingPatientMessageBuilder::class), app(AdminSettingService::class));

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
        ->and($row['proposal']['sent'])->toBeFalse()
        ->and(rawurldecode((string) $row['proposal']['whatsAppUrl']))->toContain('/booking/'.app(BookingTokenService::class)->forRequest((string) $request->uuid))
        ->and($row['canAccept'])->toBeFalse()
        ->and($row['canPropose'])->toBeFalse();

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
    $impact = fn (string $date): array => app(BookingBlockImpactService::class)->preview($therapist, new \App\Domains\Booking\DTO\CreateBookingBlockData(\App\Domains\Booking\DTO\CreateBookingBlockData::KIND_FULL_DAY, $date, $date, null, null, null, null))['requests'];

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
    test()->postJson(proposalUrl($request, 'propose'), ['date' => PROPOSE_DATE, 'time' => '14:00'])->assertUnprocessable()->assertJsonValidationErrors('request');
    test()->postJson(proposalUrl($request, 'withdraw-proposal'))->assertOk()->assertJsonPath('data.result', 'withdrawn');

    expect($request->refresh()->status)->toBe(Status::Pending);
});

it('refuses another therapist on every proposal endpoint', function (): void {
    [, , $request] = proposalSetUp();
    propose($request);
    [$other] = createRequestSetUp();
    test()->actingAs($other);

    test()->getJson(proposalUrl($request, 'times'))->assertUnprocessable();
    test()->postJson(proposalUrl($request, 'propose'), ['date' => PROPOSE_DATE, 'time' => '14:00'])->assertUnprocessable();
    test()->postJson(proposalUrl($request, 'withdraw-proposal'))->assertUnprocessable();

    expect($request->refresh()->status)->toBe(Status::TimeProposed);
});

/** The manage page as the patient sees it: signed out. */
function proposalPage(BookingRequest $request, array $headers = []): \Illuminate\Testing\TestResponse
{
    auth()->logout();

    return test()->withHeaders($headers)->getJson('/booking/'.app(BookingTokenService::class)->forRequest((string) $request->uuid));
}

function proposalPost(BookingRequest $request, string $answer): \Illuminate\Testing\TestResponse
{
    auth()->logout();

    return test()->post('/booking/'.app(BookingTokenService::class)->forRequest((string) $request->uuid).'/proposal/'.$answer);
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

    expect(proposalPage($late)->getContent())->toContain('"state":"proposal_expired"')
        ->and(proposalPage($no)->getContent())->toContain('"state":"declined"');
});

it('answers in Arabic on the manage page', function (): void {
    [, , $request] = proposalSetUp();
    propose($request);
    app()->setLocale('ar');

    expect(__('booking.manage.status_time_proposed'))->toBe('اقترحت العيادة موعداً آخر');

    proposalPage($request, ['Accept-Language' => 'ar'])->assertOk();
});
