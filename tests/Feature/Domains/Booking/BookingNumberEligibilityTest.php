<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Actions\CreateBookingRequestAction;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingStrike;
use App\Domains\Booking\Services\BookingPhoneService;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

it('lets a phone use public OTP, details, submit and patient portal booking normally', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp(capacities: [3], otp: true);

    publicFlowPickSlot($slug);
    publicFlowVerify($slug, phone: '71 123 456');

    $this->post("/book/{$slug}/review", [
        'consent' => '1',
        'cf-turnstile-response' => 'tok',
        'website' => '',
    ])->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    expect(BookingRequest::query()->sole()->status)->toBe(BookingRequestStatus::Pending);

    BookingRequest::query()->delete();
    Queue::fake();
    $patient = createRequestPatient($therapist, '71 123 456');
    $viewer = $patient->user;
    $this->actingAs($viewer);

    $portal = app(CreateBookingRequestAction::class)->executeForPortal(createRequestData($therapist, $location, [
        'date' => '2026-11-05',
        'patientType' => BookingPatientType::Returning,
        'patientId' => $patient->id,
        'fullName' => null,
    ]), $viewer);

    expect($portal->status)->toBe(R::CONFIRMED)
        ->and(AppointmentSchedule::query()->count())->toBe(1);
});

it('still returns BLOCKED when a phone reaches the strike limit', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['strike_limit' => 1]);
    $phone = createRequestPhone($therapist);
    $appointment = availabilityAppointment($therapist, $location, '2026-10-01', '10:00');
    BookingStrike::query()->create([
        'therapist_id' => $therapist->id,
        'phone_hash' => app(BookingPhoneService::class)->parse($phone->e164)->hash,
        'appointment_schedule_id' => $appointment->id,
        'created_at' => now(),
    ]);

    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::BLOCKED);
});
