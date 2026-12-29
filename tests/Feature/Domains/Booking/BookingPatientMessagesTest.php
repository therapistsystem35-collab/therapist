<?php

declare(strict_types=1);

/*
 * Patient WhatsApp messages about an online booking (decision 6). Test names carry the scenario ids
 * of docs/najdi/audits/booking-final/scenarios.md.
 */

use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\Actions\ExpireBookingRequestsAction;
use App\Domains\Booking\Actions\RejectBookingRequestAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\RejectBookingRequestData;
use App\Domains\Booking\Enums\BookingAcceptResolution;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Events\AppointmentCancelledByPatient;
use App\Domains\Booking\Jobs\SendBookingPatientMessageJob;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Models\Patient;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/CreateRequestTestHelpers.php';
require_once __DIR__.'/Support/OtpTestHelpers.php';

/** @return array{0: User, 1: list<TherapistLocation>, 2: OtpRecordingChannel} */
function patientMessageSetUp(bool $updates = true): array
{
    [$therapist, $locations] = createRequestSetUp();
    config()->set('booking.patient_updates', $updates);
    Mail::fake();
    app(AdminSettingService::class)->getOrCreate()->update(['whatsapp_reminders_enabled' => true]);
    $channel = new OtpRecordingChannel;
    app()->instance(IMessageChannel::class, $channel);
    test()->actingAs($therapist);

    return [$therapist, $locations, $channel];
}

function patientMessagePending(User $therapist, TherapistLocation $location, array $overrides = []): BookingRequest
{
    createRequestPhone($therapist, '71 123 456');
    $result = createRequestSubmit($therapist, $location, $overrides);

    return BookingRequest::query()->findOrFail($result->request->id);
}

/** @return list<string> */
function patientTemplates(OtpRecordingChannel $channel): array
{
    return array_values(array_filter(array_map(
        static fn ($message): ?string => str_starts_with((string) $message->template?->template->metaName(), 'booking_') ? $message->template->template->metaName() : null,
        $channel->sent,
    )));
}

function patientMessageAccept(BookingRequest $request, ?string $name = null): void
{
    app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id, BookingAcceptResolution::Auto, null, $name));
}

it('M01 accepted: one message with the day, time, therapist, place, map and manage link', function (): void {
    [$therapist, [$location], $channel] = patientMessageSetUp();
    $request = patientMessagePending($therapist, $location);

    patientMessageAccept($request);

    expect(patientTemplates($channel))->toBe(['booking_accepted']);
    $message = $channel->sent[array_key_last($channel->sent)];
    $body = implode('|', $message->template->bodyParameters);

    expect($message->to)->toBe('+96171123456')
        ->and($body)->toContain('Rami Khoury', 'Nov 4, 2026', '10:00 AM', $location->name, preg_replace('/\s+/', ' ', (string) $location->address))
        ->and($message->template->buttonParameters)->toHaveCount(2);

    // HUS-90: no file number and no booking code in the message, in either half or a button.
    $patient = $request->refresh()->patient()->withTrashed()->first() ?? Patient::query()->latest('id')->firstOrFail();
    $all = $body.'|'.implode('|', $message->template->buttonParameters);
    expect($message->template->bodyParameters)->toHaveCount(12)
        ->and($all)->not->toContain((string) $patient->file_no)
        ->and($all)->not->toContain((string) bookingCodeFor($patient));
});

it('M01 BUG-6 the accepted message uses the name the therapist corrected', function (): void {
    [$therapist, [$location], $channel] = patientMessageSetUp();
    $request = patientMessagePending($therapist, $location);

    patientMessageAccept($request, 'Rami El Khoury');

    expect(implode('|', $channel->sent[array_key_last($channel->sent)]->template->bodyParameters))->toContain('Rami El Khoury');
});

it('names the therapist "Dr." in the English half and "د." in the Arabic half of every patient message (HUS-173)', function (): void {
    [$therapist, [$location], $channel] = patientMessageSetUp();
    $name = $therapist->fullName();

    $rejected = patientMessagePending($therapist, $location);
    app(RejectBookingRequestAction::class)->execute(new RejectBookingRequestData([$rejected->id], 'time_unavailable'));
    patientMessageAccept(patientMessagePending($therapist, $location));

    $sent = array_values(array_filter($channel->sent, static fn ($message): bool => str_starts_with((string) $message->template?->template->metaName(), 'booking_')));
    expect($sent)->toHaveCount(2);

    foreach ($sent as $message) {
        // The Arabic half wraps each value in Unicode direction isolates.
        $vars = array_map(static fn (string $v): string => str_replace(["\u{2068}", "\u{2069}"], '', $v), $message->template->bodyParameters);
        $half = intdiv(count($vars), 2);

        expect($vars[3])->toBe('Dr. '.$name)
            ->and($vars[$half + 3])->toBe('د. '.$name)
            ->and(implode('|', array_slice($vars, $half)))->not->toContain('Dr.');
    }
});

it('M02 rejected with a listed reason carries the reason in both languages', function (): void {
    [$therapist, [$location], $channel] = patientMessageSetUp();
    $request = patientMessagePending($therapist, $location);

    app(RejectBookingRequestAction::class)->execute(new RejectBookingRequestData([$request->id], 'time_unavailable'));

    expect(patientTemplates($channel))->toBe(['booking_rejected']);
    $body = implode('|', $channel->sent[array_key_last($channel->sent)]->template->bodyParameters);
    expect($body)->toContain('Time no longer available', 'الموعد لم يعد متاحاً');
});

it('M02 the therapist own "other" words are never sent to the patient', function (): void {
    [$therapist, [$location], $channel] = patientMessageSetUp();
    $request = patientMessagePending($therapist, $location);

    app(RejectBookingRequestAction::class)->execute(new RejectBookingRequestData([$request->id], 'other', 'Owes money'));

    $body = implode('|', $channel->sent[array_key_last($channel->sent)]->template->bodyParameters);
    expect($body)->toContain('Please contact the clinic')->not->toContain('Owes money');
});

it('M03 H05 H06 expired: the patient is sent nothing, even when the job runs twice', function (): void {
    [$therapist, [$location], $channel] = patientMessageSetUp();
    $request = patientMessagePending($therapist, $location);
    $request->forceFill(['expires_at' => now()->subMinute()])->save();

    app(ExpireBookingRequestsAction::class)->execute();
    app(ExpireBookingRequestsAction::class)->execute();

    expect($request->refresh()->status->value)->toBe('expired')
        ->and(patientTemplates($channel))->toBe([]);
});

it('M04 M15 changed: moving a booked appointment tells the patient the new time', function (): void {
    [$therapist, [$location], $channel] = patientMessageSetUp();
    $request = patientMessagePending($therapist, $location);
    patientMessageAccept($request);
    $appointment = AppointmentSchedule::query()->findOrFail($request->refresh()->appointment_schedule_id);
    $channel->sent = [];

    app(AppointmentService::class)->update(new UpdateAppointmentData(
        $appointment->id, '2026-11-05', '11:00', (int) $appointment->duration, $appointment->type,
        $appointment->injury_id, $appointment->notes, $appointment->location_type, $appointment->therapist_location_id,
    ), $therapist->id);

    expect(patientTemplates($channel))->toBe(['booking_changed'])
        ->and(implode('|', $channel->sent[array_key_last($channel->sent)]->template->bodyParameters))->toContain('Nov 5, 2026', '11:00 AM');
});

it('M05 J02 cancelled by the therapist: the patient is told once', function (): void {
    [$therapist, [$location], $channel] = patientMessageSetUp();
    $request = patientMessagePending($therapist, $location);
    patientMessageAccept($request);
    $channel->sent = [];
    $id = (int) $request->refresh()->appointment_schedule_id;

    app(AppointmentService::class)->cancel($id, $therapist->id);

    expect(patientTemplates($channel))->toBe(['booking_cancelled']);
});

it('I08 M07 cancelled by the patient: they did it, so nothing is sent', function (): void {
    [$therapist, [$location], $channel] = patientMessageSetUp();
    $request = patientMessagePending($therapist, $location);
    patientMessageAccept($request);
    $channel->sent = [];

    event(new AppointmentCancelledByPatient((int) $request->id, (int) $request->refresh()->appointment_schedule_id, (int) $therapist->id));

    expect(patientTemplates($channel))->toBe([]);
});

it('J03 deleting an upcoming online booking tells the patient it is cancelled', function (): void {
    [$therapist, [$location], $channel] = patientMessageSetUp();
    $request = patientMessagePending($therapist, $location);
    patientMessageAccept($request);
    $channel->sent = [];

    app(AppointmentService::class)->delete((int) $request->refresh()->appointment_schedule_id, $therapist->id);

    expect(patientTemplates($channel))->toBe(['booking_cancelled']);
});

it('M06 a returning patient confirmed directly gets no message', function (): void {
    [$therapist, [$location], $channel] = patientMessageSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');

    patientMessagePending($therapist, $location, ['patientType' => BookingPatientType::Returning, 'bookingCode' => bookingCodeFor($patient), 'fullName' => null]);

    expect(patientTemplates($channel))->toBe([]);
});

it('M07 the same message run again sends nothing', function (): void {
    [$therapist, [$location], $channel] = patientMessageSetUp();
    Queue::fake([SendBookingPatientMessageJob::class]);
    patientMessageAccept(patientMessagePending($therapist, $location));
    $job = Queue::pushed(SendBookingPatientMessageJob::class)->sole();

    app()->call([$job, 'handle']);
    app()->call([$job, 'handle']);

    expect(patientTemplates($channel))->toBe(['booking_accepted']);
});

it('M08 a rolled back action queues no message', function (): void {
    [$therapist, [$location]] = patientMessageSetUp();
    $request = patientMessagePending($therapist, $location);
    Queue::fake([SendBookingPatientMessageJob::class]);

    try {
        DB::transaction(function () use ($request): void {
            app(RejectBookingRequestAction::class)->execute(new RejectBookingRequestData([$request->id], 'time_unavailable'));

            throw new RuntimeException('rolled back');
        });
    } catch (RuntimeException) {
    }

    Queue::assertNotPushed(SendBookingPatientMessageJob::class);
    expect($request->refresh()->status->value)->toBe('pending');
});

it('M09 a temporary WhatsApp failure is retried and a final one tells the therapist', function (): void {
    [$therapist, [$location], $channel] = patientMessageSetUp();
    Queue::fake([SendBookingPatientMessageJob::class]);
    patientMessageAccept(patientMessagePending($therapist, $location));
    $job = Queue::pushed(SendBookingPatientMessageJob::class)->sole();
    $failure = new MessageDeliveryException('provider down', previous: new RuntimeException('timeout'));
    $channel->throw = $failure;

    expect(fn () => app()->call([$job, 'handle']))->toThrow(MessageDeliveryException::class)
        ->and($job->tries)->toBe(3)
        ->and($job->backoff())->toBe([10, 30]);

    $job->failed($failure);

    expect(Notification::query()->where('type', SystemNotificationType::BOOKING_CONFIRMATION_FAILED->value)->count())->toBe(1);
});

it('M19 clinical notes on the appointment never reach the patient message', function (): void {
    [$therapist, [$location], $channel] = patientMessageSetUp();
    $request = patientMessagePending($therapist, $location);
    patientMessageAccept($request);
    $appointment = AppointmentSchedule::query()->findOrFail($request->refresh()->appointment_schedule_id);
    $appointment->forceFill(['notes' => 'SECRET-LUMBAR-PAIN'])->save();
    $channel->sent = [];

    app(AppointmentService::class)->cancel($appointment->id, $therapist->id);

    expect(patientTemplates($channel))->toBe(['booking_cancelled'])
        ->and(json_encode($channel->sent[array_key_last($channel->sent)]->template->bodyParameters))->not->toContain('SECRET-LUMBAR-PAIN');
});

it('F20 a new child booked by a parent: the accepted message goes to the parent number, the child file has no phone', function (): void {
    [$therapist, [$location], $channel] = patientMessageSetUp();
    $request = patientMessagePending($therapist, $location, ['fullName' => 'Lina Nasser', 'bookingFor' => 'child', 'bookerName' => 'Maya Nasser']);

    // The therapist's dialog: "Create as dependent", the parent named from the booker.
    app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData(
        $request->id, BookingAcceptResolution::CreateDependent, relationship: 'mother', fullName: 'Lina Nasser', guardianName: 'Maya Nasser',
    ));

    expect(patientTemplates($channel))->toBe(['booking_accepted']);
    $message = $channel->sent[array_key_last($channel->sent)];
    $child = Patient::query()->with('user')->findOrFail($request->refresh()->patient_id);

    expect($message->to)->toBe('+96171123456')
        ->and($message->template->bodyParameters[0])->toContain('Lina')
        ->and($child->user?->phone)->toBeNull();
});

it('F20 a returning child booking sends nothing to the guardian number', function (): void {
    [$therapist, [$location], $channel] = patientMessageSetUp();
    $parent = createRequestPatient($therapist, '71 123 456', 'Maya', 'Nasser');
    $child = createRequestDependent($therapist, $parent, 'Lina', 'Nasser');

    patientMessagePending($therapist, $location, ['patientType' => BookingPatientType::Returning, 'bookingCode' => bookingCodeFor($child), 'patientId' => $child->id, 'fullName' => null]);

    expect(patientTemplates($channel))->toBe([]);
});

it('sends no new patient message while the templates are not approved', function (): void {
    [$therapist, [$location], $channel] = patientMessageSetUp(updates: false);
    $request = patientMessagePending($therapist, $location);
    Queue::fake([SendBookingPatientMessageJob::class]);

    app(RejectBookingRequestAction::class)->execute(new RejectBookingRequestData([$request->id], 'time_unavailable'));

    Queue::assertNotPushed(SendBookingPatientMessageJob::class);
    expect(patientTemplates($channel))->toBe([]);
});
