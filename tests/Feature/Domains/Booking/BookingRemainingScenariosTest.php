<?php

declare(strict_types=1);

/*
 * Scenarios G20, M14 to M16, M18 and N05 of docs/najdi/audits/booking-final/scenarios.md.
 */

use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Jobs\CloseAppointmentAtEndTimeJob;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\Enums\BookingAcceptResolution;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingRequestSheetService;
use App\Domains\Settings\Services\AdminSettingService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/CreateRequestTestHelpers.php';
require_once __DIR__.'/Support/OtpTestHelpers.php';
require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

function remainingAccept(BookingRequest $request, ?string $name = null): AppointmentSchedule
{
    app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id, BookingAcceptResolution::Auto, null, $name));

    return AppointmentSchedule::query()->findOrFail($request->refresh()->appointment_schedule_id);
}

it('G20 recently booked lists new and returning bookings, newest first, and drops a cancelled one', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    Mail::fake();
    test()->actingAs($therapist);
    createRequestPhone($therapist, '71 123 456');
    $new = remainingAccept(BookingRequest::query()->findOrFail(createRequestSubmit($therapist, $location)->request->id), 'Nadine Haddad');

    $this->travel(1)->minutes();
    $patient = createRequestPatient($therapist, '70 222 333', 'Karim', 'Saleh');
    createRequestPhone($therapist, '70 222 333');
    createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'bookingCode' => bookingCodeFor($patient), 'fullName' => null, 'startTime' => '11:00']);

    $sheet = app(BookingRequestSheetService::class);
    $recent = $sheet->recentlyBooked((int) $therapist->id);

    expect(array_column($recent, 'returning'))->toBe([true, false])
        ->and($recent[1]['name'])->toBe('Nadine Haddad')
        ->and($recent[1]['locationName'])->toBe($location->name)
        ->and(array_column($recent, 'timeLabel'))->toBe(['11:00 AM', '10:00 AM']);

    app(AppointmentService::class)->cancel((int) $new->id, $therapist->id);

    expect(array_column($sheet->recentlyBooked((int) $therapist->id), 'returning'))->toBe([true]);
});

it('M14 M15 M16 the reminder is armed on accept, moves with a change and is dropped on cancel', function (): void {
    Queue::fake([SendAppointmentReminderJob::class, CloseAppointmentAtEndTimeJob::class]);
    [$therapist, [$location]] = createRequestSetUp();
    Mail::fake();
    assignTherapistBasicAutomationPlan($therapist);
    app(AdminSettingService::class)->getOrCreate()->update(['whatsapp_reminders_enabled' => true]);
    test()->actingAs($therapist);
    createRequestPhone($therapist, '71 123 456');
    $appointment = remainingAccept(BookingRequest::query()->findOrFail(createRequestSubmit($therapist, $location)->request->id));

    expect($appointment->reminder_job_id)->not->toBeNull();
    $first = Queue::pushed(SendAppointmentReminderJob::class)->last();

    app(AppointmentService::class)->update(new UpdateAppointmentData(
        $appointment->id, '2026-11-05', '11:00', (int) $appointment->duration, $appointment->type,
        $appointment->injury_id, $appointment->notes, $appointment->location_type, $appointment->therapist_location_id,
    ), $therapist->id);
    $moved = Queue::pushed(SendAppointmentReminderJob::class)->last();

    expect($appointment->refresh()->reminder_job_id)->not->toBeNull()
        ->and($moved->delay)->not->toEqual($first->delay);

    app(AppointmentService::class)->cancel((int) $appointment->id, $therapist->id);

    expect($appointment->refresh()->reminder_job_id)->toBeNull();
});

it('M18 a long Arabic name reaches the appointment and the pages unchanged', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    Mail::fake();
    test()->actingAs($therapist);
    createRequestPhone($therapist, '71 123 456');
    $name = 'عبد الرحمن محمد عبد العزيز الخطيب الحسيني';
    $appointment = remainingAccept(BookingRequest::query()->findOrFail(createRequestSubmit($therapist, $location, ['fullName' => $name])->request->id));

    expect($appointment->patient->fullName())->toBe($name)
        ->and(app(BookingRequestSheetService::class)->recentlyBooked((int) $therapist->id)[0]['name'])->toBe($name);
});

it('N05 a status, source, price or patient id posted by hand is ignored', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $this->get("/book/{$slug}");
    publicFlowPickSlot($slug);
    $forged = ['status' => 'accepted', 'source' => 'portal', 'price' => 0, 'patient_id' => 1, 'therapist_id' => 1, 'confirmed_directly' => 1];
    publicFlowDetails($slug, ['full_name' => 'Rami Khoury', 'phone' => '71 123 456'] + $forged)->assertRedirect();

    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''] + $forged)
        ->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    $request = BookingRequest::query()->sole();
    expect($request->status)->toBe(BookingRequestStatus::Pending)
        ->and($request->confirmed_directly)->toBeFalse()
        ->and($request->patient_id)->toBeNull()
        ->and((int) $request->therapist_id)->toBe((int) $therapist->id)
        ->and($request->getRawOriginal('source'))->not->toBe('portal');
});
