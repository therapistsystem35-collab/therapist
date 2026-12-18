<?php

declare(strict_types=1);

/*
 * Scenarios of docs/najdi/audits/booking-final/scenarios.md that no earlier test named. Each test name
 * starts with its scenario ids.
 */

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\Actions\ChangeAppointmentByPatientAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingAcceptResolution as Choice;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Booking\Repositories\BookingBlockRepository;
use App\Domains\Booking\Services\BookingOtpService;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Services\BookingRequestSheetService;
use App\Domains\Booking\Support\BookingCodeInput;
use App\Domains\Booking\Support\BookingConfigGuard;
use App\Domains\Booking\Support\BookingDigits;
use App\Domains\Booking\Support\BookingPatientName;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;

require_once __DIR__.'/Support/CreateRequestTestHelpers.php';
require_once __DIR__.'/Support/OtpTestHelpers.php';

// The phone parser hashes every number; the C tests call it without a booking set-up.
beforeEach(fn () => config()->set('booking.phone_hash_key', 'test-booking-phone-hash-key'));

function gapSetUp(array $settings = [], array $capacities = [1]): array
{
    [$therapist, $locations] = createRequestSetUp($settings, $capacities);
    Mail::fake();

    return [$therapist, $locations];
}

function gapSlots($therapist, $location, string $date, BookingPatientType $type = BookingPatientType::New): array
{
    return array_map(
        static fn ($slot): string => $slot->startTime,
        app(IAvailabilityService::class)->slotsForDate(new SlotQueryData((int) $therapist->id, (int) $location->id, $date, $type)),
    );
}

function gapSubmit($therapist, $location, string $phone = '71 123 456', array $overrides = [])
{
    createRequestPhone($therapist, $phone);

    return createRequestSubmit($therapist, $location, $overrides);
}

function gapReturning($therapist, $location, Patient $patient, string $phone, string $time = '10:00', string $date = '2026-11-04')
{
    return gapSubmit($therapist, $location, $phone, ['patientType' => BookingPatientType::Returning, 'bookingCode' => bookingCodeFor($patient), 'patientId' => $patient->id, 'fullName' => null, 'startTime' => $time, 'date' => $date]);
}

function gapAccept(BookingRequest|int $request, Choice $choice = Choice::Auto, ?string $relationship = null, ?string $name = null)
{
    return app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request instanceof BookingRequest ? $request->id : $request, $choice, $relationship, $name));
}

function gapRequest(int $id): BookingRequest
{
    return BookingRequest::query()->findOrFail($id);
}

// ─── A. Link and page ──────────────────────────────────────────────────────

it('A08 a deactivated or deleted therapist takes no bookings', function (string $case): void {
    [$therapist, [$location]] = gapSetUp();
    $slug = BookingSettings::query()->where('therapist_id', $therapist->id)->value('slug');

    $case === 'deactivated' ? $therapist->forceFill(['is_active' => false])->save() : $therapist->delete();

    expect(gapSlots($therapist, $location, '2026-11-04'))->toBe([]);
    $page = $this->getJson(route('booking.public.landing', ['slug' => $slug]));
    expect($page->json('screen'))->toBeIn(['closed', 'inactive']);
})->with(['deactivated', 'deleted']);

it('A13 a location not offered online is not listed', function (): void {
    [$therapist, [$first, $second]] = gapSetUp([], [1, 1]);
    BookingLocationSettings::query()->where('therapist_location_id', $second->id)->update(['offered' => false]);

    expect(gapSlots($therapist, $second, '2026-11-04'))->toBe([])
        ->and(gapSlots($therapist, $first, '2026-11-04'))->not->toBe([]);
});

it('A14 when every location is full the landing page offers no next time', function (): void {
    [$therapist, [$first, $second]] = gapSetUp([], [1, 1]);
    BookingBlock::factory()->create(['therapist_id' => $therapist->id, 'therapist_location_id' => null, 'start_date' => '2026-11-01', 'end_date' => '2027-03-01', 'start_time' => null, 'end_time' => null]);

    expect(app(IAvailabilityService::class)->firstSlotByType((int) $therapist->id, (int) $first->id, [BookingPatientType::New]))->toBe(['new' => null])
        ->and(app(IAvailabilityService::class)->firstSlotByType((int) $therapist->id, (int) $second->id, [BookingPatientType::New]))->toBe(['new' => null]);
});

// ─── B. Date and time ──────────────────────────────────────────────────────

it('B14 a manual appointment removes the time', function (): void {
    [$therapist, [$location]] = gapSetUp();
    AppointmentSchedule::factory()->create(['therapist_id' => $therapist->id, 'therapist_location_id' => $location->id, 'date' => '2026-11-04', 'time' => '10:00', 'duration' => 60, 'status' => AppointmentStatus::Scheduled]);

    expect(gapSlots($therapist, $location, '2026-11-04'))->not->toContain('10:00', '10:30')->toContain('11:00');
});

it('B21 B22 month end, year end and the last minutes of a day are offered on their own date', function (): void {
    [$therapist, [$location]] = gapSetUp(['horizon_days' => 90]);
    BookingWorkingHours::query()->where('therapist_id', $therapist->id)->delete();

    foreach (range(0, 6) as $weekday) {
        BookingWorkingHours::factory()->create(['therapist_id' => $therapist->id, 'therapist_location_id' => $location->id, 'weekday' => $weekday, 'start_time' => '22:00', 'end_time' => '23:59']);
    }

    foreach (['2026-11-30', '2026-12-01', '2026-12-31', '2027-01-01'] as $date) {
        expect(gapSlots($therapist, $location, $date))->toContain('22:00')->not->toContain('23:30');
    }
});

// ─── C. Phone and code ─────────────────────────────────────────────────────

it('C01 accepts every Lebanese mobile prefix', function (string $raw, string $e164): void {
    expect(app(BookingPhoneService::class)->parse($raw)->e164)->toBe($e164);
})->with([
    ['03 123 456', '+9613123456'], ['70 123 456', '+96170123456'], ['71 123 456', '+96171123456'],
    ['76 123 456', '+96176123456'], ['78 812 345', '+96178812345'], ['81 123 456', '+96181123456'],
]);

it('C02 C03 C04 one person however the number is written', function (string $raw): void {
    expect(app(BookingPhoneService::class)->parse($raw)->e164)->toBe('+96171123456');
})->with(['+96171123456', '0096171123456', '071 123 456', '71-123-456', '(71) 123 456', '+961 (71) 123-456', '٧١١٢٣٤٥٦']);

it('C05 refuses too short, too long and letters', function (string $raw): void {
    expect(fn () => app(BookingPhoneService::class)->parse($raw))->toThrow(InvalidBookingPhoneException::class);
})->with(['123', '71 123', '71 123 456 789 000', 'abcdefgh', '']);

it('C04 a code typed with Arabic digits is read', function (): void {
    expect(BookingDigits::toAscii('١٢٣٤۵۶'))->toBe('123456');
});

it('C14 C22 the test code works only with the flag on, and a code works only once', function (): void {
    [$therapist] = gapSetUp();
    config()->set('booking.otp_enabled', true);
    config()->set('booking.test_otp', false);
    $phone = app(BookingPhoneService::class)->parse('71 123 456');
    $otp = app(BookingOtpService::class);
    $otp->issue((int) $therapist->id, $phone, 'ip-a');

    expect($otp->verify((int) $therapist->id, $phone, BookingOtpService::TEST_CODE)->status)->toBe('wrong_code');

    config()->set('booking.test_otp', true);
    test()->travelTo(now()->addMinutes(2));
    $otp->issue((int) $therapist->id, $phone, 'ip-a');

    expect($otp->verify((int) $therapist->id, $phone, '١٢٣٤٥٦')->status)->toBe('verified')
        ->and($otp->verify((int) $therapist->id, $phone, BookingOtpService::TEST_CODE)->status)->not->toBe('verified');
});

it('C23 production refuses to boot with the test code flag on', function (): void {
    config()->set('booking.test_otp', true);
    $app = Mockery::mock(Illuminate\Contracts\Foundation\Application::class);
    $app->shouldReceive('environment')->with('production')->andReturnTrue();
    $app->shouldReceive('runningInConsole')->andReturnFalse();

    expect(fn () => BookingConfigGuard::check($app))->toThrow(RuntimeException::class, 'BOOKING_TEST_OTP');
});

it('C18 C19 C20 a verified number counts only for itself and only until the session ends', function (): void {
    [$therapist, [$location]] = gapSetUp();
    config()->set('booking.otp_enabled', true);

    createRequestPhone($therapist, '71 123 456', otpVerified: true);
    createRequestPhone($therapist, '70 111 222');
    expect(createRequestSubmit($therapist, $location)->status)->toBe('not_verified');

    createRequestPhone($therapist, '70 111 222', otpVerified: true);
    test()->travelTo(now()->addMinutes(31));
    expect(createRequestSubmit($therapist, $location, ['date' => '2026-11-05'])->status)->toBe('not_verified');
});

// ─── D. New patient ────────────────────────────────────────────────────────

it('D03 D04 D09 names: hyphen and apostrophe pass; one letter, digits, emoji, markup and very long are refused', function (): void {
    expect(BookingPatientName::clean("Jean-Pierre O'Neill"))->toBe("Jean-Pierre O'Neill");

    foreach (['A', 'Rami 2', 'Rami 😀', '<script>alert(1)</script>', "Rami'; DROP TABLE users;--", str_repeat('a', 200)] as $bad) {
        expect(BookingPatientName::clean($bad))->toBeNull();
    }
});

it('D18 a new request is allowed again after the patient cancels the first', function (): void {
    [$therapist, [$location]] = gapSetUp();
    $first = gapSubmit($therapist, $location);
    app(App\Domains\Booking\Actions\CancelBookingRequestByPatientAction::class)->execute($first->plainToken);

    $second = gapSubmit($therapist, $location);

    expect($second->status)->toBe('pending')->and($second->request->id)->not->toBe($first->request->id);
});

// ─── E. Returning patient ──────────────────────────────────────────────────

it('E06 reads a booking code with spaces, dashes, lower case and Arabic digits', function (string $typed): void {
    expect(BookingCodeInput::normalize($typed))->toBe('A7K4M9QD');
})->with(['A7K4M9QD', ' a7k4m9qd ', 'a7k4 m9qd', 'A7K4-M9QD', 'A٧K٤M٩QD', 'a۷k۴m۹qd']);

it('E15 E16 E17 the same patient cannot hold two overlapping times, but may book a second time that day', function (): void {
    [$therapist, [$first, $second]] = gapSetUp([], [3, 3]);
    $patient = createRequestPatient($therapist, '71 123 456');

    expect(gapReturning($therapist, $first, $patient, '71 123 456')->status)->toBe('confirmed')
        ->and(gapReturning($therapist, $first, $patient, '71 123 456')->status)->toBe('patient_busy')
        ->and(gapReturning($therapist, $second, $patient, '71 123 456', '10:30')->status)->toBeIn(['patient_busy', 'slot_unavailable'])
        ->and(gapReturning($therapist, $first, $patient, '71 123 456', '14:00')->status)->toBe('confirmed');
});

it('E19 F05 F06 a parent and two children with the same name are told apart by file number', function (): void {
    [$therapist, [$location]] = gapSetUp(['max_upcoming_per_phone' => 5], [3]);
    $parent = createRequestPatient($therapist, '71 123 456', 'Maya', 'Nasser');
    $one = createRequestDependent($therapist, $parent, 'Lina', 'Nasser');
    $two = createRequestDependent($therapist, $parent, 'Lina', 'Nasser');

    foreach ([[$parent, '09:00'], [$one, '10:00'], [$two, '11:00']] as [$patient, $time]) {
        $result = gapReturning($therapist, $location, $patient, '71 123 456', $time);

        expect($result->status)->toBe('confirmed')
            ->and((int) AppointmentSchedule::query()->findOrFail($result->appointmentId)->patient_id)->toBe((int) $patient->id);
    }
});

it('E20 after the clinic changes the phone, the old one fails and the new one works', function (): void {
    [$therapist, [$location]] = gapSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    $patient->user->update(['phone' => '+96170111222']);

    expect(gapReturning($therapist, $location, $patient, '71 123 456')->status)->toBe('file_not_found')
        ->and(gapReturning($therapist, $location, $patient, '70 111 222')->status)->toBe('confirmed');
});

// ─── F. Guardian and dependent ─────────────────────────────────────────────

it('F01 F02 F08 F09 F10 F11 the therapist adds the patient as a dependent of the number with the right relationship', function (string $relationship): void {
    [$therapist, [$location]] = gapSetUp();
    $owner = createRequestPatient($therapist, '71 123 456', 'Maya', 'Nasser');
    $request = gapRequest(gapSubmit($therapist, $location, '71 123 456', ['fullName' => 'Sami Haddad', 'bookingFor' => 'other', 'bookerName' => 'Maya Nasser'])->request->id);
    $this->actingAs($therapist);

    gapAccept($request, Choice::CreateDependent, $relationship);

    $patient = Patient::query()->findOrFail($request->refresh()->patient_id);
    expect($patient->id)->not->toBe($owner->id)
        ->and($patient->user->phone)->toBeNull()
        ->and(GuardianPatient::query()->active()->where('patient_id', $patient->id)->value('relationship'))->toBe($relationship);
})->with(['mother', 'father', 'son', 'daughter', 'sibling', 'grandparent', 'legal guardian', 'other']);

it('F03 a parent with an account at another therapist books a child here', function (): void {
    [$therapist, [$location]] = gapSetUp();
    $parent = User::factory()->patient()->create(['phone' => '+96171123456']);
    Patient::factory()->create(['user_id' => $parent->id, 'therapist_id' => User::factory()->therapist()->create()->id]);
    $request = gapRequest(gapSubmit($therapist, $location, '71 123 456', ['fullName' => 'Lina Nasser', 'bookingFor' => 'child', 'bookerName' => 'Maya Nasser'])->request->id);
    $this->actingAs($therapist);

    gapAccept($request, Choice::CreateDependent, 'mother');

    $child = Patient::query()->findOrFail($request->refresh()->patient_id);
    expect($child->user_id)->not->toBe($parent->id)
        ->and(GuardianPatient::query()->active()->where('patient_id', $child->id)->value('guardian_user_id'))->toBe($parent->id);
});

it('F12 F16 an adult marked as a child can be booked as their own patient, and one number keeps one account', function (): void {
    [$therapist, [$location]] = gapSetUp();
    createRequestPatient($therapist, '71 123 456', 'Maya', 'Nasser');
    $request = gapRequest(gapSubmit($therapist, $location, '71 123 456', ['fullName' => 'Maya Nasser', 'bookingFor' => 'child', 'bookerName' => 'Maya Nasser'])->request->id);
    $this->actingAs($therapist);
    $users = User::query()->count();

    gapAccept($request, Choice::Auto);

    expect(User::query()->count())->toBe($users)
        ->and(User::query()->where('phone', '+96171123456')->count())->toBe(1);
});

// ─── G. Accept and reject ──────────────────────────────────────────────────

it('G07 G08 accept is refused when the location stopped being offered or the day is now full, with nothing saved', function (string $case): void {
    [$therapist, [$location]] = gapSetUp([], [3]);
    $request = gapRequest(gapSubmit($therapist, $location)->request->id);
    $this->actingAs($therapist);

    if ($case === 'location') {
        BookingLocationSettings::query()->where('therapist_location_id', $location->id)->update(['offered' => false]);
    } else {
        BookingSettings::query()->where('therapist_id', $therapist->id)->update(['daily_cap' => 1]);
        AppointmentSchedule::factory()->onlineBooking()->create(['therapist_id' => $therapist->id, 'therapist_location_id' => $location->id, 'date' => '2026-11-04', 'time' => '15:00', 'duration' => 30, 'status' => AppointmentStatus::Scheduled]);
    }

    $patients = Patient::query()->count();
    $result = gapAccept($request);

    expect($result->status)->not->toBe('accepted')
        ->and($request->refresh()->status->value)->toBe('pending')
        ->and(Patient::query()->count())->toBe($patients);
})->with(['location', 'daily cap']);

it('G14 accepting above the upcoming limit warns and is still allowed', function (): void {
    [$therapist, [$location]] = gapSetUp(['max_upcoming_per_phone' => 1], [3]);
    $request = gapRequest(gapSubmit($therapist, $location)->request->id);
    $patient = createRequestPatient($therapist, '70 111 222');
    BookingRequest::factory()->create(['therapist_id' => $therapist->id, 'phone_hash' => $request->phone_hash, 'status' => 'accepted',
        'appointment_schedule_id' => AppointmentSchedule::factory()->onlineBooking()->create(['therapist_id' => $therapist->id, 'patient_id' => $patient->id, 'therapist_location_id' => $location->id, 'date' => '2026-11-06', 'time' => '10:00', 'duration' => 30, 'status' => AppointmentStatus::Scheduled])->id]);
    $this->actingAs($therapist);

    $row = app(BookingRequestSheetService::class)->rows((int) $therapist->id)[0];
    expect($row['limitWarning'])->not->toBeNull()
        ->and(gapAccept($request)->status)->toBe('accepted');
});

it('G19 the pending list shrinks after each answer', function (): void {
    [$therapist, [$location]] = gapSetUp([], [3]);
    $one = gapSubmit($therapist, $location)->request->id;
    $two = gapSubmit($therapist, $location, '70 111 222')->request->id;
    $this->actingAs($therapist);
    $sheet = app(BookingRequestSheetService::class);

    expect($sheet->pendingIds((int) $therapist->id))->toBe([$one, $two]);
    gapAccept($one);
    expect($sheet->pendingIds((int) $therapist->id))->toBe([$two]);
});

it('G21 a failure while accepting rolls back the patient file, the appointment and the request', function (): void {
    [$therapist, [$location]] = gapSetUp();
    $request = gapRequest(gapSubmit($therapist, $location)->request->id);
    $this->actingAs($therapist);
    $users = User::query()->count();
    AppointmentSchedule::creating(static function (): void {
        throw new RuntimeException('write failed');
    });

    expect(fn () => gapAccept($request))->toThrow(RuntimeException::class);

    expect($request->refresh()->status->value)->toBe('pending')
        ->and(User::query()->count())->toBe($users)
        ->and(AppointmentSchedule::query()->where('therapist_id', $therapist->id)->count())->toBe(0);
});

// ─── I, J. Changes ─────────────────────────────────────────────────────────

it('I13 the patient change works from the time the therapist has just moved it to', function (): void {
    [$therapist, [$location]] = gapSetUp([], [2]);
    $patient = createRequestPatient($therapist, '71 123 456');
    $booked = gapReturning($therapist, $location, $patient, '71 123 456', '10:00', '2026-11-05');
    $appointment = AppointmentSchedule::query()->findOrFail($booked->appointmentId);
    $this->actingAs($therapist);
    app(AppointmentService::class)->update(new UpdateAppointmentData($appointment->id, '2026-11-06', '11:00', (int) $appointment->duration, $appointment->type, null, 'therapist note', $appointment->location_type, (int) $location->id), $therapist->id);

    $result = app(ChangeAppointmentByPatientAction::class)->execute($booked->plainToken, (int) $location->id, '2026-11-06', '14:00');

    expect($result->status)->toBe('changed')
        ->and($appointment->refresh()->notes)->toBe('therapist note')
        ->and(substr((string) $appointment->time, 0, 5))->toBe('14:00');
});

it('J08 J09 J11 shorter hours, lower capacity or a location no longer offered leave booked appointments and flag waiting requests', function (string $case): void {
    [$therapist, [$location]] = gapSetUp([], [2]);
    $patient = createRequestPatient($therapist, '70 111 222');
    $booked = gapReturning($therapist, $location, $patient, '70 111 222', '10:00');
    gapSubmit($therapist, $location);
    $this->actingAs($therapist);

    match ($case) {
        'hours' => BookingWorkingHours::query()->where('therapist_id', $therapist->id)->update(['start_time' => '13:00']),
        'capacity' => BookingLocationSettings::query()->where('therapist_location_id', $location->id)->update(['capacity' => 1]),
        'removed' => BookingLocationSettings::query()->where('therapist_location_id', $location->id)->update(['offered' => false]),
    };

    $row = app(BookingRequestSheetService::class)->rows((int) $therapist->id)[0];

    expect(AppointmentSchedule::query()->findOrFail($booked->appointmentId)->status)->toBe(AppointmentStatus::Scheduled)
        ->and($row['canAccept'])->toBeFalse()
        ->and($row['conflictText'])->not->toBeNull();
})->with(['hours', 'capacity', 'removed']);

it('J12 the pages and messages read the location name and address as they are now', function (): void {
    [$therapist, [$location]] = gapSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    $booked = gapReturning($therapist, $location, $patient, '71 123 456');
    $location->update(['name' => 'New Name', 'address' => 'New Street 5']);

    $this->getJson(route('booking.manage.show', ['token' => $booked->plainToken]))
        ->assertJsonPath('props.view.location.name', 'New Name')
        ->assertJsonPath('props.view.location.address', 'New Street 5');
});

// ─── K. Per location settings ──────────────────────────────────────────────

it('K01 K08 K10 hours and settings of one location change only that location', function (): void {
    [$therapist, [$first, $second]] = gapSetUp([], [1, 1]);
    BookingWorkingHours::query()->where('therapist_location_id', $second->id)->update(['start_time' => '14:00']);
    $before = gapSlots($therapist, $first, '2026-11-04');

    BookingLocationSettings::query()->where('therapist_location_id', $second->id)->update(['new_duration_min' => 90, 'min_notice_hours' => 72]);

    expect(gapSlots($therapist, $first, '2026-11-04'))->toBe($before)
        ->and(gapSlots($therapist, $second, '2026-11-04'))->toBe([])
        ->and(gapSlots($therapist, $second, '2026-11-11'))->toContain('14:00');
});

it('K03 a location may have its own session length', function (): void {
    [$therapist, [$first, $second]] = gapSetUp([], [1, 1]);
    BookingLocationSettings::query()->where('therapist_location_id', $second->id)->update(['new_duration_min' => 90]);
    $at = static fn ($location): int => app(IAvailabilityService::class)->slotsForDate(new SlotQueryData((int) $therapist->id, (int) $location->id, '2026-11-04', BookingPatientType::New))[0]->durationMin;

    expect($at($second))->toBe(90)->and($at($first))->not->toBe(90);

    $request = gapRequest(gapSubmit($therapist, $second)->request->id);
    expect((int) $request->duration_min)->toBe(90);
});

it('K04 a location daily limit closes only that location', function (): void {
    [$therapist, [$first, $second]] = gapSetUp([], [3, 3]);
    BookingLocationSettings::query()->where('therapist_location_id', $first->id)->update(['daily_cap' => 1]);
    $patient = createRequestPatient($therapist, '71 123 456');
    gapReturning($therapist, $first, $patient, '71 123 456');

    expect(gapSlots($therapist, $first, '2026-11-04'))->toBe([])
        ->and(gapSlots($therapist, $second, '2026-11-04'))->not->toBe([]);
});

// ─── M, N. Messages and security ───────────────────────────────────────────

it('M17 booking very close to the appointment arms at most one reminder', function (): void {
    Queue::fake([App\Domains\Appointments\Jobs\SendAppointmentReminderJob::class]);
    [$therapist, [$location]] = gapSetUp(['min_notice_hours' => 0]);
    $patient = createRequestPatient($therapist, '71 123 456');
    $booked = gapReturning($therapist, $location, $patient, '71 123 456', '11:00', '2026-11-02');

    expect($booked->status)->toBe('confirmed');
    expect(Queue::pushed(App\Domains\Appointments\Jobs\SendAppointmentReminderJob::class)->count())->toBeLessThanOrEqual(1);
});

it('N03 a file of another therapist cannot be chosen at accept', function (): void {
    [$therapist, [$location]] = gapSetUp();
    $request = gapRequest(gapSubmit($therapist, $location)->request->id);
    $other = Patient::factory()->create(['therapist_id' => User::factory()->therapist()->create()->id]);
    $this->actingAs($therapist);

    $result = app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id, Choice::BookFile, patientId: $other->id));

    expect($result->status)->not->toBe('accepted')
        ->and($request->refresh()->patient_id)->toBeNull();
});

it('N08 every public booking route is rate limited', function (): void {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route): bool => str_starts_with($route->uri(), 'book/') || str_starts_with($route->uri(), 'booking/'));

    expect($routes->count())->toBeGreaterThan(10);

    foreach ($routes as $route) {
        expect($route->gatherMiddleware())->toContain('throttle:booking-public')->toContain('web');
    }
});

it('N12 a huge payload is refused and stores nothing', function (): void {
    [$therapist, [$location]] = gapSetUp();
    $result = gapSubmit($therapist, $location, '71 123 456', ['fullName' => str_repeat('a', 100000)]);

    expect($result->status)->toBe('invalid_input')->and(BookingRequest::query()->count())->toBe(0);
});

// ─── F. Guardian confirmation through the endpoints ────────────────────────

// The "yes, this is the guardian" box must reach the service through both real add-patient endpoints.

function guardianOnOtherName(string $phone): User
{
    return User::factory()->patient()->create(['first_name' => 'Stored', 'last_name' => 'Parent', 'phone' => $phone]);
}

function guardianLinkOf(string $firstName): ?int
{
    $patient = Patient::query()->whereHas('user', fn ($query) => $query->where('first_name', $firstName))->first();

    return $patient === null ? null : GuardianPatient::query()->active()->where('patient_id', $patient->id)->value('guardian_user_id');
}

it('F15 the therapist add-patient form asks first, then links once confirmed', function (): void {
    [$therapist] = gapSetUp();
    $parent = guardianOnOtherName('+96178123123');
    $payload = [
        'addForm_firstName' => 'Kiddo', 'addForm_lastName' => 'Haddad', 'addForm_dob' => now()->subYears(8)->toDateString(),
        'addForm_isClinicPatient' => true, 'addForm_hasGuardian' => true, 'addForm_guardianFirstName' => 'Typed', 'addForm_guardianLastName' => 'Other',
        'addForm_guardianPhone' => '+96178123123', 'addForm_guardianRelationship' => 'mother',
    ];

    $this->actingAs($therapist)->postJson('/api/physio/patients', $payload)
        ->assertUnprocessable()->assertJsonValidationErrors(['addForm_guardianConfirmed']);
    expect(guardianLinkOf('Kiddo'))->toBeNull();

    $this->postJson('/api/physio/patients', [...$payload, 'addForm_guardianConfirmed' => true])->assertCreated();
    expect(guardianLinkOf('Kiddo'))->toBe($parent->id);
});

it('F15 the admin add-patient form asks first, then links once confirmed', function (): void {
    [$therapist] = gapSetUp();
    $parent = guardianOnOtherName('+96178124124');
    $profile = TherapistProfile::query()->where('user_id', $therapist->id)->firstOrFail();
    $payload = [
        'first_name' => 'Junior', 'last_name' => 'Haddad', 'date_of_birth' => now()->subYears(8)->toDateString(), 'gender' => 'female',
        'therapist_id' => EncryptedId::encode((int) $profile->id), 'is_clinic_patient' => true,
        'guardian_first_name' => 'Typed', 'guardian_last_name' => 'Other', 'guardian_phone' => '+96178124124', 'guardian_relationship' => 'mother',
    ];
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->postJson('/api/admin/patients', $payload)
        ->assertUnprocessable()->assertJsonValidationErrors(['guardian_confirmed']);
    expect(guardianLinkOf('Junior'))->toBeNull();

    $this->postJson('/api/admin/patients', [...$payload, 'guardian_confirmed' => true])->assertSuccessful();
    expect(guardianLinkOf('Junior'))->toBe($parent->id);
});

it('F02 accepting a child links the parent account that proved the number, whatever name was typed', function (): void {
    [$therapist, [$location]] = gapSetUp();
    $parent = guardianOnOtherName('+96171123456');
    $request = gapRequest(gapSubmit($therapist, $location, '71 123 456', ['fullName' => 'Lina Nasser', 'bookingFor' => 'child', 'bookerName' => 'Mama Lina'])->request->id);
    $this->actingAs($therapist);

    gapAccept($request, Choice::CreateDependent, 'mother');

    expect(GuardianPatient::query()->active()->where('patient_id', $request->refresh()->patient_id)->value('guardian_user_id'))->toBe($parent->id);
});

it('F15 accepting a child on a number that belongs to a staff account gives a reason, not a crash', function (): void {
    [$therapist, [$location]] = gapSetUp();
    User::factory()->therapist()->create(['phone' => '+96171123456']);
    $request = gapRequest(gapSubmit($therapist, $location, '71 123 456', ['fullName' => 'Lina Nasser', 'bookingFor' => 'child', 'bookerName' => 'Maya Nasser'])->request->id);
    $this->actingAs($therapist);

    $result = gapAccept($request, Choice::CreateDependent, 'mother');

    expect($result->accepted())->toBeFalse()
        ->and($result->message)->not->toBe('')
        ->and($request->refresh()->patient_id)->toBeNull();
});

it('G07 accepting after the location was switched off gives that reason, not "full"', function (): void {
    [$therapist, [$location]] = gapSetUp();
    $request = gapRequest(gapSubmit($therapist, $location)->request->id);
    BookingLocationSettings::query()->where('therapist_location_id', $location->id)->update(['offered' => false]);
    $this->actingAs($therapist);

    expect(gapAccept($request)->message)->toBe(__('booking.sheet.error_location_closed'));
});

it('H07 a request past its expiry is not listed by a block preview or counted as waiting', function (): void {
    [$therapist, [$location]] = gapSetUp();
    $request = gapRequest(gapSubmit($therapist, $location)->request->id);
    $blocks = app(BookingBlockRepository::class);
    $pending = static fn (): int => $blocks->pendingRequestsBetween((int) $therapist->id, $request->date->toDateString(), $request->date->toDateString(), null)->count();
    $stats = static fn (): array => app(IBookingRequestRepository::class)->countPublicLinkOutcomesBetween((int) $therapist->id, CarbonImmutable::now()->subDay(), CarbonImmutable::now()->addDay());
    expect($pending())->toBe(1)->and($stats()['waiting'])->toBe(1);

    $request->forceFill(['expires_at' => CarbonImmutable::now()->subMinute()->setTimezone((string) config('app.timezone'))])->save();

    expect($pending())->toBe(0)->and($stats()['waiting'])->toBe(0)->and($stats()['declined'])->toBe(1);
});

test('G03: the accept dialog offers the name of a new patient for correction, and the corrected name is saved', function () {
    [$therapist, [$location]] = gapSetUp();
    gapSubmit($therapist, $location, '71 123 456', ['fullName' => 'Nda Khouri']);
    $request = BookingRequest::query()->where('therapist_id', $therapist->id)->firstOrFail();

    $rows = app(BookingRequestSheetService::class)->rows((int) $therapist->id);
    $auto = collect($rows[0]['accept']['choices'])->firstWhere('value', Choice::Auto->value);

    expect($auto['needsName'])->toBeTrue();

    test()->actingAs($therapist);
    gapAccept($request, Choice::Auto, null, 'Nada Khoury');

    expect(Patient::query()->with('user')->findOrFail(gapRequest($request->id)->patient_id)->user->fullName())->toBe('Nada Khoury');
});
