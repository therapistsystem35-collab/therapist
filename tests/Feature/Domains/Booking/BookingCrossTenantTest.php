<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Actions\CancelAppointmentByPatientAction;
use App\Domains\Booking\Actions\CancelBookingRequestByPatientAction;
use App\Domains\Booking\Actions\CreateBookingRequestAction;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingStrike;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;

require_once __DIR__.'/Support/AcceptTestHelpers.php';
require_once __DIR__.'/Support/BookingSetupTestHelpers.php';

/*
| Spec 15.5.2, B12: every booking action a signed in user can call from the browser acts only on their
| own records. Therapist B (or patient B) calls each Livewire method with A's ids: nothing changes, and
| the answer is the same one a missing id gets, so B learns nothing about A's records.
*/

const CROSS_TENANT_MISSING_ID = 987654321;

/**
 * Therapist A with a pending request, a strike on its phone and a manual appointment; therapist B signed in.
 *
 * @return array{a: User, b: User, request: BookingRequest, appointment: AppointmentSchedule, strike: BookingStrike}
 */
function crossTenantSheetSetUp(): array
{
    [$a, [$location]] = acceptSetUp(['strike_limit' => 3], [2]);
    $request = acceptPending($a, $location);
    $appointment = availabilityAppointment($a, $location, '2026-11-05', '10:00');
    $strike = BookingStrike::query()->create([
        'therapist_id' => $a->id,
        'phone_hash' => app(BookingPhoneService::class)->parse('71 123 456')->hash,
        'appointment_schedule_id' => availabilityAppointment($a, $location, '2026-10-01', '10:00')->id,
        'created_at' => now(),
    ]);

    [$b, , [$bLocation]] = availabilityScenario();
    availabilityHours($b, $bLocation, [0, 1, 2, 3, 4, 5, 6], '08:00', '20:00');
    test()->actingAs($b);

    return ['a' => $a, 'b' => $b, 'request' => $request, 'appointment' => $appointment, 'strike' => $strike];
}

function crossTenantUnchanged(array $s): void
{
    expect($s['request']->fresh()->status)->toBe(BookingRequestStatus::Pending)
        ->and($s['request']->fresh()->decided_by)->toBeNull()
        ->and(AppointmentSchedule::query()->where('therapist_id', $s['b']->id)->count())->toBe(0)
        ->and(BookingStrike::query()->whereKey($s['strike']->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->whereIn('action', ['booking_request.accepted', 'booking_request.rejected', 'booking_strike.reset'])->count())->toBe(0);
}

// ─── Pending sheet ─────────────────────────────────────────────────────────











// ─── Patient profile strikes ───────────────────────────────────────────────



// ─── Calendar drag and resize, Save anyway ─────────────────────────────────





// ─── Patient portal ────────────────────────────────────────────────────────

/**
 * Patient A with a pending request and a confirmed appointment at one therapist; patient B, a patient of
 * the same therapist on another phone, signed in.
 *
 * @return array{pending: BookingRequest, confirmed: BookingRequest, aPatient: Patient}
 */
function crossTenantPortalSetUp(): array
{
    [$therapist, [$location]] = createRequestSetUp(['max_upcoming_per_phone' => 3], [2]);
    $aPatient = createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
    $viewer = User::query()->findOrFail($aPatient->user_id);
    test()->actingAs($viewer);
    app(CreateBookingRequestAction::class)->executeForPortal(createRequestData($therapist, $location, [
        'patientType' => BookingPatientType::Returning,
        'patientId' => $aPatient->id,
        'fullName' => null,
        'ip' => '127.0.0.1',
    ]), $viewer);
    $confirmed = BookingRequest::query()->where('confirmed_directly', true)->sole();
    $pending = acceptPending($therapist, $location, '71 123 456', 'Ahmad Nasser', ['date' => '2026-11-05']);

    $bPatient = createRequestPatient($therapist, '71 999 888', 'Rima', 'Saad');
    test()->actingAs(User::query()->findOrFail($bPatient->user_id));

    return ['pending' => $pending, 'confirmed' => $confirmed, 'aPatient' => $aPatient];
}

it('cancels no request or appointment of another patient, with the missing booking answer', function (string $method): void {
    $s = crossTenantPortalSetUp();
    $id = $method === 'cancelRequest' ? $s['pending']->id : $s['confirmed']->id;

    $viewer = auth()->user();
    $cancel = $method === 'cancelRequest'
        ? app(CancelBookingRequestByPatientAction::class)
        : app(CancelAppointmentByPatientAction::class);

    foreach ([$id, CROSS_TENANT_MISSING_ID] as $target) {
        expect($cancel->executeForPortal($target, $viewer)->status)->toBe('gone');
    }

    expect($s['pending']->fresh()->status)->toBe(BookingRequestStatus::Pending)
        ->and(AppointmentSchedule::query()->sole()->status->value)->toBe('scheduled')
        ->and(AuditLog::query()->whereIn('action', ['booking_request.cancelled_by_patient', 'appointment.cancelled_by_patient'])->count())->toBe(0);
})->with(['cancelRequest', 'cancelAppointment']);

it('books nothing for another patient file, with the missing file answer', function (): void {
    $s = crossTenantPortalSetUp();
    $confirmed = $s['confirmed'];
    $viewer = auth()->user();
    $answers = [];

    foreach ([$s['aPatient']->id, CROSS_TENANT_MISSING_ID] as $patientId) {
        $answers[] = app(CreateBookingRequestAction::class)->executeForPortal(createRequestData(
            User::query()->findOrFail((int) $confirmed->therapist_id),
            \App\Domains\Therapists\Models\TherapistLocation::query()->findOrFail((int) $confirmed->therapist_location_id),
            [
                'patientType' => BookingPatientType::Returning,
                'patientId' => $patientId,
                'fullName' => null,
                'startTime' => '11:00',
                'ip' => '127.0.0.1',
            ],
        ), $viewer)->status;
    }

    expect($answers[0])->toBe($answers[1])
        ->and($answers[0])->not->toBe(\App\Domains\Booking\DTO\CreateBookingRequestResult::CONFIRMED)
        ->and(AppointmentSchedule::query()->count())->toBe(1)
        ->and(BookingRequest::query()->count())->toBe(2);
});
