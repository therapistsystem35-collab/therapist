<?php

declare(strict_types=1);

use App\Domains\Booking\Actions\CreateBookingRequestAction;
use App\Domains\Booking\DTO\CreateBookingRequestData;
use App\Domains\Booking\DTO\CreateBookingRequestResult;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Services\BookingOtpService;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Support\BookingFlowState;
use App\Domains\Booking\Support\BookingPhone;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Illuminate\Support\Str;

require_once __DIR__.'/AvailabilityTestHelpers.php';

if (! function_exists('createRequestSetUp')) {
    /**
     * A fixed Monday 10:00 Beirut, booking on, a known hash key and one therapist
     * with `count($capacities)` offered locations open 08:00 to 20:00 every day.
     *
     * @param  array<string, mixed>  $settings
     * @param  list<int>  $capacities
     * @return array{0: User, 1: list<TherapistLocation>}
     */
    function createRequestSetUp(array $settings = [], array $capacities = [1]): array
    {
        config()->set('booking.enabled', true);
        config()->set('booking.phone_hash_key', 'test-booking-phone-hash-key');
        test()->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 2)->setTime(10, 0));

        [$therapist, , $locations] = availabilityScenario(array_merge(['slot_step_min' => 15], $settings), $capacities);

        foreach ($locations as $location) {
            availabilityHours($therapist, $location, [0, 1, 2, 3, 4, 5, 6], '08:00', '20:00');
        }

        return [$therapist, $locations];
    }
}

if (! function_exists('createRequestPhone')) {
    /**
     * Puts the phone from the details step in the session the way the public flow does. With
     * $otpVerified it also passed a code, as BookingOtpService records it (spec 7.4).
     */
    function createRequestPhone(User $therapist, string $rawPhone = '71 123 456', bool $otpVerified = false): BookingPhone
    {
        $phone = app(BookingPhoneService::class)->parse($rawPhone);
        BookingFlowState::for((int) $therapist->id)->setPhone($phone);

        if ($otpVerified) {
            session()->put(BookingOtpService::SESSION_PREFIX.$therapist->id, [
                'phone_hash' => $phone->hash,
                'e164' => $phone->e164,
                'expires_at' => now()->addMinutes(30)->getTimestamp(),
            ]);
        }

        return $phone;
    }
}

if (! function_exists('createRequestPatient')) {
    /**
     * A patient file at this therapist whose user owns `$rawPhone`.
     */
    function createRequestPatient(User $therapist, string $rawPhone, string $first = 'Ahmad', string $last = 'Nasser'): Patient
    {
        $phone = app(BookingPhoneService::class)->parse($rawPhone);
        $user = User::factory()->patient()->create([
            'first_name' => $first,
            // No random middle name: tests compare the full name against "$first $last".
            'middle_name' => null,
            'last_name' => $last,
            'phone' => $phone->e164,
        ]);

        return Patient::factory()->create(['user_id' => $user->id, 'therapist_id' => $therapist->id]);
    }
}

if (! function_exists('createRequestDependent')) {
    /**
     * A dependent patient file linked to the phone owner through an active guardian link.
     */
    function createRequestDependent(User $therapist, Patient $ownerPatient, string $first = 'Lina', string $last = 'Nasser'): Patient
    {
        $child = Patient::factory()->create([
            'user_id' => User::factory()->patient()->create(['first_name' => $first, 'last_name' => $last, 'phone' => null])->id,
            'therapist_id' => $therapist->id,
        ]);

        GuardianPatient::factory()->create([
            'guardian_user_id' => $ownerPatient->user_id,
            'patient_id' => $child->id,
            'relationship' => 'mother',
        ]);

        return $child;
    }
}

$GLOBALS['createRequestIpCounter'] ??= 0;

if (! function_exists('createRequestData')) {
    /**
     * Wednesday 4 Nov 2026 10:00 at the first location unless overridden.
     *
     * @param  array<string, mixed>  $overrides  CreateBookingRequestData constructor arguments
     */
    function createRequestData(User $therapist, TherapistLocation $location, array $overrides = []): CreateBookingRequestData
    {
        return new CreateBookingRequestData(...array_merge([
            'therapistId' => $therapist->id,
            'therapistLocationId' => $location->id,
            'date' => '2026-11-04',
            'startTime' => '10:00',
            'patientType' => BookingPatientType::New,
            'patientId' => null,
            'fullName' => 'Rami Khoury',
            'consent' => true,
            'idempotencyKey' => (string) Str::uuid(),
            'turnstileToken' => 'turnstile-ok',
            'honeypot' => null,
            // A fresh address per call so the three per day limit only bites where a test asks for it.
            'ip' => '203.0.113.'.(++$GLOBALS['createRequestIpCounter'] % 250 + 1),
            'utm' => null,
        ], $overrides));
    }
}

if (! function_exists('createRequestSubmit')) {
    /**
     * @param  array<string, mixed>  $overrides
     */
    function createRequestSubmit(User $therapist, TherapistLocation $location, array $overrides = []): CreateBookingRequestResult
    {
        // v1.8: a direct confirm needs a phone that passed a code (or the portal). A returning submit gets the
        // session phone marked verified unless the test passes 'verified' => false; a new patient's phone stays
        // as the test put it unless it passes 'verified' => true.
        $returning = ($overrides['patientType'] ?? null) === BookingPatientType::Returning;
        $verified = (bool) ($overrides['verified'] ?? $returning);
        unset($overrides['verified']);

        $session = BookingFlowState::for((int) $therapist->id)->phone();

        if ($verified && $session !== null) {
            session()->put(BookingOtpService::SESSION_PREFIX.$therapist->id, [
                'phone_hash' => $session->phoneHash,
                'e164' => $session->e164,
                'expires_at' => now()->addMinutes(30)->getTimestamp(),
            ]);
        }

        return app(CreateBookingRequestAction::class)->execute(createRequestData($therapist, $location, $overrides));
    }
}
