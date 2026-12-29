<?php

declare(strict_types=1);

/*
 * Every booking notice to a therapist is written in the therapist's own language (users.locale) read when the
 * job runs, not the page language it was queued from. A therapist who never chose gets the app locale.
 */

use App\Core\Render\Interface\IRenderer;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Jobs\NotifyTherapistOfBookingRequestJob;
use App\Domains\Booking\Jobs\SendBookingTherapistChangeMailJob;
use App\Domains\Booking\Mail\BookingConfirmedMail;
use App\Domains\Booking\Mail\BookingProposalNotSentMail;
use App\Domains\Booking\Mail\BookingRequestMail;
use App\Domains\Booking\Services\BookingTherapistNotifier;
use App\Domains\Notifications\Models\Notification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

/** A returning patient books directly; the mail job and the notice job are held, as on a busy queue. */
function localeBookReturning($therapist, $location): void
{
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456', otpVerified: true);
    createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'bookingCode' => bookingCodeFor($patient), 'fullName' => null]);
}

function localeRunHeld(): void
{
    foreach ([...Queue::pushed(NotifyTherapistOfBookingRequestJob::class), ...Queue::pushed(SendBookingTherapistChangeMailJob::class)] as $job) {
        app()->call([$job, 'handle']);
    }
}

it('writes the booked email in the language the therapist has when the job runs, not when it was queued', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    Mail::fake();
    Queue::fake([NotifyTherapistOfBookingRequestJob::class, SendBookingTherapistChangeMailJob::class]);
    $therapist->forceFill(['locale' => 'en'])->save();

    localeBookReturning($therapist, $location);
    $therapist->forceFill(['locale' => 'ar'])->save();
    localeRunHeld();

    Mail::assertQueued(BookingConfirmedMail::class, 1);
    $mail = Mail::queued(BookingConfirmedMail::class)->first();
    $mail->render();
    [$rendered] = array_slice(app(IRenderer::class)->rendered(), -1);

    expect($mail->locale)->toBe('ar')
        ->and($mail->envelope()->subject)->toBe(__('booking_mail.confirmed.subject', ['patient' => 'Ahmad Nasser', 'date' => $mail->dateLabel, 'time' => $mail->timeLabel], 'ar'))
        ->and($rendered['locale'])->toBe('ar');
    expect(Notification::query()->where('to_user_id', $therapist->id)->where('type', 'booking_confirmed')->value('title'))->toContain('حجز');
});

it('writes a new request email in the therapist language read when the job runs', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    Mail::fake();
    Queue::fake([NotifyTherapistOfBookingRequestJob::class]);
    $therapist->forceFill(['locale' => 'en'])->save();

    acceptPending($therapist, $location);
    $therapist->forceFill(['locale' => 'ar'])->save();
    localeRunHeld();

    Mail::assertQueued(BookingRequestMail::class, fn (BookingRequestMail $mail): bool => $mail->locale === 'ar');
});

it('uses the app locale for a therapist who never chose a language', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    Mail::fake();
    Queue::fake([NotifyTherapistOfBookingRequestJob::class]);
    config()->set('app.locale', 'ar');
    $therapist->forceFill(['locale' => null])->save();

    acceptPending($therapist, $location);
    localeRunHeld();

    Mail::assertQueued(BookingRequestMail::class, fn (BookingRequestMail $mail): bool => $mail->locale === 'ar');
});

it('writes the proposal-not-sent email right to left when the therapist reads Arabic', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    Mail::fake();
    $request = acceptPending($therapist, $location);
    $therapist->forceFill(['locale' => 'ar'])->save();
    config()->set('app.locale', 'en');

    app(BookingTherapistNotifier::class)->proposalNotSent($request->id);

    Mail::assertQueued(BookingProposalNotSentMail::class, fn (BookingProposalNotSentMail $mail): bool => $mail->locale === 'ar'
        && str_starts_with($mail->buttonLabel, __('booking_mail.proposal_not_sent.button', [], 'ar'))
        // The React renderer sets dir="rtl" from this locale (MailRendererContractTest checks the Arabic case).
        && $mail->mailLocale() === 'ar');
});

it('writes the in-app notices that had no request language in the therapist language', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $request = acceptPending($therapist, $location);
    $therapist->forceFill(['locale' => 'ar'])->save();
    config()->set('app.locale', 'en');
    $notifier = app(BookingTherapistNotifier::class);

    $notifier->linkPaused($therapist->id);
    $notifier->confirmationNotDelivered($request->id);
    $notifier->patientMessageNotDelivered($request->id);

    $titles = Notification::query()->where('to_user_id', $therapist->id)->pluck('title')->all();
    expect($titles)->toContain(__('booking_mail.link_paused.title', [], 'ar'), __('booking_mail.confirmation_failed.subject', [], 'ar'), __('booking_mail.message_failed.subject', [], 'ar'));
});
