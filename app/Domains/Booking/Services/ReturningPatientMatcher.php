<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\Interface\Services\IReturningPatientMatcher;
use App\Domains\Booking\Support\BookingNameMasker;
use App\Domains\Booking\Support\PatientCandidate;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reads Patient and GuardianPatient directly, the same way
 * BookingPhoneService::findPhoneOwner() reads User. One private query feeds all
 * three methods so the masked list and the server checks cannot drift apart.
 *
 * Patients of other therapists are never returned, counted or confirmed
 * (edge case 44). Guardian links count only while `revoked_at` is null.
 */
final class ReturningPatientMatcher implements IReturningPatientMatcher
{
    public function candidatesFor(int $therapistId, string $comparablePhone): array
    {
        $owner = $this->owner($comparablePhone);

        if ($owner === null) {
            return [];
        }

        return $this->reachable($therapistId, $owner, withTrashed: false)
            ->with('user:id,first_name,last_name')
            ->orderBy('id')
            ->get()
            ->map(fn (Patient $patient): PatientCandidate => new PatientCandidate(
                (int) $patient->id,
                BookingNameMasker::mask($patient->user?->first_name, $patient->user?->last_name),
                (int) $patient->user_id === (int) $owner->id,
            ))
            ->values()
            ->all();
    }

    public function isCandidate(int $therapistId, string $comparablePhone, int $patientId): bool
    {
        return $this->matches($therapistId, $comparablePhone, $patientId, withTrashed: false);
    }

    public function isPlausible(int $therapistId, string $comparablePhone, int $patientId): bool
    {
        return $this->matches($therapistId, $comparablePhone, $patientId, withTrashed: true);
    }

    private function matches(int $therapistId, string $comparablePhone, int $patientId, bool $withTrashed): bool
    {
        $owner = $this->owner($comparablePhone);

        if ($owner === null) {
            return false;
        }

        return $this->reachable($therapistId, $owner, $withTrashed)->whereKey($patientId)->exists();
    }

    /**
     * Oldest account wins when legacy rows share one phone_normalized, same
     * rule as BookingPhoneService::findPhoneOwner().
     */
    private function owner(string $comparablePhone): ?User
    {
        if ($comparablePhone === '') {
            return null;
        }

        return User::query()->where('phone_normalized', $comparablePhone)->orderBy('id')->first();
    }

    /**
     * @return Builder<Patient>
     */
    private function reachable(int $therapistId, User $owner, bool $withTrashed): Builder
    {
        return Patient::query()
            ->when($withTrashed, fn (Builder $q) => $q->withTrashed())
            ->where('therapist_id', $therapistId)
            ->where(function (Builder $q) use ($owner): void {
                $q->where('user_id', $owner->id)
                    ->orWhereIn('id', GuardianPatient::query()
                        ->active()
                        ->where('guardian_user_id', $owner->id)
                        ->select('patient_id'));
            });
    }
}
