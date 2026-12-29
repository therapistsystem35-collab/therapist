<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Booking\Actions\RejectBookingRequestAction;
use App\Domains\Booking\DTO\RejectBookingRequestData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestSource;
use App\Domains\Booking\Jobs\SendBookingPatientMessageJob;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/CreateRequestTestHelpers.php';
require_once __DIR__.'/Support/OtpTestHelpers.php';

/*
 * HUS-171: the rejected WhatsApp carries the listed reason, goes to new patients only, and is off unless
 * BOOKING_PATIENT_UPDATES is on (templates not yet approved by Meta). Message shape: BookingPatientMessagesTest M02.
 */

/** @return array{0: User, 1: BookingRequest, 2: OtpRecordingChannel} a new patient's pending request */
function rejectedSetUp(bool $updates = true): array
{
    [$therapist, [$location]] = createRequestSetUp();
    config()->set('booking.patient_updates', $updates);
    Mail::fake();
    app(AdminSettingService::class)->getOrCreate()->update(['whatsapp_reminders_enabled' => true]);
    $channel = new OtpRecordingChannel;
    app()->instance(IMessageChannel::class, $channel);
    test()->actingAs($therapist);
    createRequestPhone($therapist, '71 123 456');
    $request = BookingRequest::query()->findOrFail(createRequestSubmit($therapist, $location)->request->id);

    return [$therapist, $request, $channel];
}

/** @return list<string> the booking_* templates sent */
function rejectedTemplates(OtpRecordingChannel $channel): array
{
    return array_values(array_filter(array_map(
        static fn ($message): ?string => str_starts_with((string) $message->template?->template->metaName(), 'booking_') ? $message->template->template->metaName() : null,
        $channel->sent,
    )));
}

it('HUS-171 the rejected message carries the listed reason as a variable, in the English and the Arabic half', function (string $reason, string $english, string $arabic): void {
    [, $request, $channel] = rejectedSetUp();

    // "Other" needs the therapist's own words, which stay private (M02).
    app(RejectBookingRequestAction::class)->execute(new RejectBookingRequestData([$request->id], $reason, $reason === 'other' ? 'Owes money' : null));

    expect(rejectedTemplates($channel))->toBe(['booking_rejected']);
    $body = $channel->sent[array_key_last($channel->sent)]->template->bodyParameters;
    $half = intdiv(count($body), 2);

    // Order per docs/whatsapp-booking-templates.md: name, date, time, therapist, reason; the Arabic half repeats it.
    expect($body)->toHaveCount(10)
        ->and($body[4])->toBe($english)
        ->and($body[$half + 4])->toContain($arabic)
        ->and($channel->sent[array_key_last($channel->sent)]->to)->toBe('+96171123456')
        ->and(implode('|', $body))->not->toContain('Owes money');
})->with([
    'time unavailable' => ['time_unavailable', 'Time no longer available', 'الموعد لم يعد متاحاً'],
    'not taking new' => ['not_taking_new', 'Not taking new patients right now', 'لا نستقبل مرضى جدداً حالياً'],
    'other asks to contact the clinic' => ['other', 'Please contact the clinic', 'يرجى التواصل مع العيادة'],
]);

it('HUS-171 a returning patient whose waiting request is rejected is sent nothing', function (string $source): void {
    [$therapist, $request, $channel] = rejectedSetUp();
    $patient = createRequestPatient($therapist, '70 111 222');
    $request->forceFill(['patient_type' => BookingPatientType::Returning->value, 'patient_id' => $patient->id, 'source' => $source])->save();
    Queue::fake([SendBookingPatientMessageJob::class]);

    $result = app(RejectBookingRequestAction::class)->execute(new RejectBookingRequestData([$request->id], 'time_unavailable'));

    expect($result->rejectedIds)->toBe([$request->id])
        ->and(rejectedTemplates($channel))->toBe([]);
    Queue::assertNotPushed(SendBookingPatientMessageJob::class);
})->with([
    'public link' => [BookingRequestSource::PublicLink->value],
    'patient portal' => [BookingRequestSource::PatientPortal->value],
]);

it('HUS-171 with BOOKING_PATIENT_UPDATES off a rejected new patient is sent nothing, through the therapist route too', function (): void {
    [, $request, $channel] = rejectedSetUp(updates: false);
    Queue::fake([SendBookingPatientMessageJob::class]);

    $this->postJson('/api/physio/booking-requests/reject', ['ids' => [EncryptedId::encode((int) $request->id)], 'reason' => 'time_unavailable'])
        ->assertOk();

    expect($request->refresh()->status->value)->toBe('rejected')
        ->and(rejectedTemplates($channel))->toBe([]);
    Queue::assertNotPushed(SendBookingPatientMessageJob::class);
});

it('HUS-171 the patient updates flag is off by default', function (): void {
    // phpunit.xml forces the env to false, so the default itself is read from the config and example files.
    expect(file_get_contents(config_path('booking.php')))->toContain("'patient_updates' => (bool) env('BOOKING_PATIENT_UPDATES', false)")
        ->and(file_get_contents(base_path('.env.example')))->toMatch('/^BOOKING_PATIENT_UPDATES=false$/m')
        ->and(config('booking.patient_updates'))->toBeFalse();
});
