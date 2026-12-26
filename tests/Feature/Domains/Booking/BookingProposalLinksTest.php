<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Booking\Actions\ExpireBookingRequestsAction;
use App\Domains\Booking\Actions\ProposeBookingTimeAction;
use App\Domains\Booking\Actions\SendBookingTimeProposalAction;
use App\Domains\Booking\Actions\WithdrawTimeProposalAction;
use App\Domains\Booking\Enums\BookingRequestStatus as Status;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingTokenService;
use App\Domains\Notifications\Models\Notification;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

/** Accept and reject links of a proposed time (the buttons of booking_time_proposed). */
const LINK_DATE = '2026-11-05';

function linkSetUp(): array
{
    [$therapist, [$location]] = acceptSetUp();
    config()->set('booking.patient_updates', false);

    return [$therapist, $location, acceptPending($therapist, $location, overrides: ['verified' => true])];
}

/** Saves a time and sends it to the patient, as the delayed job does. */
function linkPropose(BookingRequest $request, string $time = '11:30', bool $send = true): void
{
    app(ProposeBookingTimeAction::class)->execute($request->id, LINK_DATE, $time);

    if ($send) {
        test()->travel((int) config('booking.proposal_send_delay_minutes'))->minutes();
        app(SendBookingTimeProposalAction::class)->execute($request->id, (int) $request->refresh()->proposal_version);
    }
}

function linkToken(BookingRequest $request): string
{
    return app(BookingTokenService::class)->forRequest((string) $request->uuid);
}

function linkOpen(BookingRequest $request, string $path): TestResponse
{
    auth()->logout();

    return test()->getJson('/booking/'.$path.'/'.linkToken($request));
}

/** @return array<string, mixed> what a state looks like to the database */
function linkSnapshot(BookingRequest $request): array
{
    $fresh = BookingRequest::query()->findOrFail($request->id);

    return [$fresh->status->value, $fresh->updated_at?->toIso8601String(), $fresh->proposals_sent, AuditLog::query()->count()];
}

it('opens /booking/accept/{token} and /booking/reject/{token} without changing anything and highlights the choice', function (string $path, string $highlight): void {
    [, , $request] = linkSetUp();
    linkPropose($request);
    $before = linkSnapshot($request);

    $page = linkOpen($request, $path)->assertOk()->assertHeader('X-Robots-Tag');

    expect($page->getContent())->toContain('"answerProposal":true', '"highlight":"'.$highlight.'"')
        ->and(linkSnapshot($request))->toBe($before);

    // Opening twice (a link previewer, then the patient) still changes nothing.
    linkOpen($request, $path)->assertOk();
    expect(linkSnapshot($request))->toBe($before);
})->with([['accept', 'accept'], ['reject', 'reject']]);

it('highlights nothing on the plain manage link', function (): void {
    [, , $request] = linkSetUp();
    linkPropose($request);

    auth()->logout();

    expect(test()->getJson('/booking/'.linkToken($request))->assertOk()->getContent())->toContain('"highlight":null');
});

it('shows the real state on the accept link when the proposal is no longer open', function (): void {
    [$therapist, , $request] = linkSetUp();
    linkPropose($request);
    test()->actingAs($therapist);
    app(WithdrawTimeProposalAction::class)->execute($request->id);

    $page = linkOpen($request, 'accept');
    $page = linkOpen($request, 'accept')->assertOk();

    expect($page->getContent())->toContain('"answerProposal":false', '"highlight":null', '"notice":"proposal_withdrawn"');
});

it('shows a proposal sent to the patient and since replaced by an unsent draft as withdrawn, and the answer does nothing', function (): void {
    [, , $request] = linkSetUp();
    linkPropose($request);
    $sentVersion = (int) $request->refresh()->proposals_sent;
    // A new time is saved as a draft: the patient has nothing to answer until it is sent.
    linkPropose($request, '12:30', send: false);

    foreach (['accept', 'reject'] as $path) {
        expect(linkOpen($request, $path)->assertOk()->getContent())->toContain('"answerProposal":false', '"notice":"proposal_withdrawn"');
    }

    auth()->logout();
    test()->post('/booking/'.linkToken($request).'/proposal/confirm', ['version' => $sentVersion])->assertRedirect();

    expect($request->refresh()->status)->toBe(Status::TimeProposed);

    // Once the new proposal is sent the normal proposal view is back.
    test()->travel((int) config('booking.proposal_send_delay_minutes'))->minutes();
    app(SendBookingTimeProposalAction::class)->execute($request->id, (int) $request->refresh()->proposal_version);

    expect(linkOpen($request, 'accept')->getContent())->toContain('"answerProposal":true')->not->toContain('proposal_withdrawn');
});

it('shows an expired proposal as rejected while the status stays expired, frees the slot and tells the therapist', function (): void {
    [$therapist, , $request] = linkSetUp();
    linkPropose($request);
    test()->travel(13)->hours();
    app(ExpireBookingRequestsAction::class)->execute();

    expect($request->refresh()->status)->toBe(Status::Expired);

    foreach (['', 'accept/', 'reject/'] as $prefix) {
        $page = test()->getJson('/booking/'.$prefix.linkToken($request))->assertOk()->getContent();
        expect($page)->toContain('"state":"rejected"', '"answerProposal":false')->not->toContain('proposal_expired');
    }

    expect(Notification::query()->where('to_user_id', $therapist->id)->where('message', 'like', '%did not answer the time you proposed%')->count())->toBe(1);
});
