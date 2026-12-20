<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneE164Normalizer;

/**
 * The phone an appointment's patient is reached on, as the booking hash the limits and strikes key by
 * (spec 15.3, 14.3): the patient's own phone, or for a dependent without one the phone of an active
 * guardian, oldest link first, the same order the reminders use. Hashed over the comparable form, so it
 * equals the `phone_hash` a booking from that phone gets (decision 8).
 *
 * Reads Patient and GuardianPatient directly, as ReturningPatientMatcher does.
 */
final class BookingHolderPhone
{
    public function __construct(
        private readonly BookingPhoneService $phones,
        private readonly PhoneE164Normalizer $normalizer,
    ) {}

    /**
     * Null for a guest booking, a missing file, or a patient with no phone to reach them on.
     */
    public function hashForPatient(?int $patientId): ?string
    {
        if ($patientId === null) {
            return null;
        }

        $patient = Patient::withTrashed()->with('user')->find($patientId);

        if ($patient === null) {
            return null;
        }

        $own = $this->comparable($patient->user);

        if ($own !== null) {
            return $this->phones->hash($own);
        }

        $guardians = GuardianPatient::query()
            ->active()
            ->with('guardianUser')
            ->where('patient_id', $patientId)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        foreach ($guardians as $link) {
            $phone = $this->comparable($link->guardianUser);

            if ($phone !== null) {
                return $this->phones->hash($phone);
            }
        }

        return null;
    }

    private function comparable(?User $user): ?string
    {
        $comparable = $user !== null ? $this->normalizer->comparable((string) $user->phone) : '';

        return $comparable !== '' ? $comparable : null;
    }
}
