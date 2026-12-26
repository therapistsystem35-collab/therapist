<?php

declare(strict_types=1);

use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Booking\Enums\BookingPatientType;

require_once __DIR__.'/Support/CreateRequestTestHelpers.php';
require_once __DIR__.'/Support/BookingScreenTestHelpers.php';

/*
| Recheck 5: each location shows its own street address and phone on the manage link, also after the
| therapist moves the appointment to the other location. The public limit screen shows the phone of the
| location picked in the flow, so it differs from a manage link of an appointment at another location by
| design, not by a bug.
*/

it('the manage link shows the address and phone of the appointment location, not another location', function (): void {
    [$therapist, [$one, $two]] = createRequestSetUp([], [2, 2]);
    $one->update(['address' => '1 Hamra Street', 'phone' => '+96171000001']);
    $two->update(['address' => '2 Verdun Avenue', 'phone' => '+96171000002']);
    $patient = createRequestPatient($therapist, '70 222 333');
    createRequestPhone($therapist, '70 222 333');
    $result = createRequestSubmit($therapist, $two, ['patientType' => BookingPatientType::Returning, 'bookingCode' => bookingCodeFor($patient), 'fullName' => null]);
    $token = $result->plainToken;

    $text = bookingScreenText($this->get('/booking/'.$token)->assertOk());
    expect($text)->toContain('2 Verdun Avenue')->toContain('+961 71 000 002')->not->toContain('Hamra')->not->toContain('71 000 001');

    // The therapist moves it to the other location: the link follows the appointment.
    $appointment = AppointmentSchedule::query()->findOrFail($result->appointmentId);
    app(AppointmentService::class)->update(new UpdateAppointmentData(
        $appointment->id, $appointment->date->toDateString(), substr((string) $appointment->time, 0, 5), (int) $appointment->duration, $appointment->type,
        $appointment->injury_id, $appointment->notes, $appointment->location_type, (int) $one->id,
    ), (int) $therapist->id);

    $text = bookingScreenText($this->get('/booking/'.$token)->assertOk());
    expect($text)->toContain('1 Hamra Street')->toContain('+961 71 000 001')->not->toContain('Verdun');
});
