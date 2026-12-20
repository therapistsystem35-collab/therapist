<?php

declare(strict_types=1);

/*
 * Scenarios S13, S15 and S66 of docs/najdi/audits/booking-flow/final-progress.md.
 */

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\Actions\AnswerTimeProposalAction;
use App\Domains\Booking\Actions\ProposeBookingTimeAction;
use App\Domains\Booking\Actions\SendBookingTimeProposalAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\AcceptBookingRequestResult as AR;
use App\Domains\Booking\DTO\CreateBookingRequestResult as CR;
use App\Domains\Booking\DTO\TimeProposalResult as TR;
use App\Domains\Booking\Enums\BookingRequestStatus as Status;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Services\BookingTokenService;
use App\Domains\Settings\Services\AdminSettingService;

require_once __DIR__.'/Support/AcceptTestHelpers.php';
require_once __DIR__.'/Support/OtpTestHelpers.php';

function openAccept(BookingRequest $request): AR
{
    return app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id));
}

function openRecordingChannel(): OtpRecordingChannel
{
    config()->set('booking.patient_updates', true);
    app(AdminSettingService::class)->getOrCreate()->update(['whatsapp_reminders_enabled' => true]);
    $channel = new OtpRecordingChannel;
    app()->instance(IMessageChannel::class, $channel);

    return $channel;
}

it('S13 accept after the patient cancelled is refused cleanly: no appointment, no WhatsApp', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    $channel = openRecordingChannel();
    $request->update(['status' => Status::CancelledByPatient]);

    $result = openAccept($request);

    expect($result->status)->toBe(AR::ALREADY_HANDLED)
        ->and($result->message)->toBe('This request was already handled.')
        ->and($request->refresh()->status)->toBe(Status::CancelledByPatient)
        ->and(AppointmentSchedule::query()->count())->toBe(0)
        ->and($channel->sent)->toBe([]);
});

it('S15 two pending requests for the same slot: the first accept wins, the second is refused as full', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $first = acceptPending($therapist, $location);
    $second = acceptPending($therapist, $location, '70 222 333', 'Sara Aoun', ['startTime' => '11:00']);
    // Both are pending for 10:00 (capacity 1); the hold normally prevents this, so force the clash.
    $second->update(['start_time' => '10:00']);

    expect(openAccept($first)->status)->toBe(AR::ACCEPTED);

    $result = openAccept($second);

    expect($result->status)->toBe(AR::SLOT_FULL)
        ->and($result->message)->toBe('This time is now full.')
        ->and($second->refresh()->status)->toBe(Status::Pending)
        ->and(AppointmentSchedule::query()->count())->toBe(1);
});

it('S66 online booking turned off keeps open requests working and blocks new public ones', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    config()->set('booking.patient_updates', false);
    $pending = acceptPending($therapist, $location, overrides: ['verified' => true]);
    $proposed = acceptPending($therapist, $location, '70 222 333', 'Sara Aoun', ['verified' => true, 'startTime' => '11:00']);
    expect(app(ProposeBookingTimeAction::class)->execute($proposed->id, '2026-11-05', '14:00')->status)->toBe(TR::PROPOSED);

    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => false]);

    // The delayed send still goes out, the patient can confirm, the therapist can accept the pending one.
    $this->travel((int) config('booking.proposal_send_delay_minutes'))->minutes();
    app(SendBookingTimeProposalAction::class)->execute($proposed->id, (int) $proposed->refresh()->proposal_version);
    expect($proposed->refresh()->proposals_sent)->toBe(1);

    $token = app(BookingTokenService::class)->forRequest((string) $proposed->uuid);
    expect(app(AnswerTimeProposalAction::class)->execute($token, true, 1)->status)->toBe(TR::CONFIRMED)
        ->and($proposed->refresh()->status)->toBe(Status::Accepted)
        ->and(openAccept($pending)->status)->toBe(AR::ACCEPTED)
        ->and(AppointmentSchedule::query()->count())->toBe(2);

    createRequestPhone($therapist, '71 999 888');
    expect(createRequestSubmit($therapist, $location, ['fullName' => 'New Person', 'verified' => true, 'startTime' => '12:00'])->status)->toBeIn([CR::CLOSED, CR::LINK_PAUSED]);
    expect(BookingRequest::query()->count())->toBe(2);
});
