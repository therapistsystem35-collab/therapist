<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\Interface\Services\IReturningPatientMatcher;
use App\Domains\Booking\Support\BookingFileNumber;
use App\Domains\Booking\Support\BookingNameMasker;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reads Patient and GuardianPatient directly, the same way BookingPhoneService::findPhoneOwner()
 * reads User. Patients of other therapists are never returned or counted (edges 44, 49). Guardian
 * links count only while `revoked_at` is null. Soft deleted patients never match: the removedFile
 * reads are the only ones that see them, so the accept dialog can offer to restore one (edge 35).
 */
final class ReturningPatientMatcher implements IReturningPatientMatcher
{
    public function matchFile(int $therapistId, string $comparablePhone, string $fileNumber): ?int
    {
        // The same three queries run for every input, found or not, so a miss of any kind costs
        // the same (spec 7.2 step 4 item 4).
        $forms = BookingFileNumber::forms($fileNumber);
        $ownerId = (int) ($this->owner($comparablePhone)?->id ?? 0);

        $files = Patient::query()
            ->where('therapist_id', $therapistId)
            ->whereRaw('upper(file_no) in ('.implode(', ', array_fill(0, max(1, count($forms)), '?')).')', $forms !== [] ? $forms : [''])
            ->get(['id', 'user_id']);

        $guarded = GuardianPatient::query()
            ->active()
            ->where('guardian_user_id', $ownerId)
            ->whereIn('patient_id', $files->isNotEmpty() ? $files->pluck('id')->all() : [0])
            ->pluck('patient_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $matches = $files->filter(fn (Patient $patient): bool => $ownerId > 0
            && ((int) $patient->user_id === $ownerId || in_array((int) $patient->id, $guarded, true)));

        // Two rows that differ only in letter case can never both be one patient's file: no match.
        return $matches->count() === 1 ? (int) $matches->first()->id : null;
    }

    public function isCandidate(int $therapistId, string $comparablePhone, int $patientId): bool
    {
        $owner = $this->owner($comparablePhone);

        if ($owner === null) {
            return false;
        }

        return $this->reachable($therapistId, $owner)->whereKey($patientId)->exists();
    }

    public function phoneHasFile(int $therapistId, string $comparablePhone): bool
    {
        $owner = $this->owner($comparablePhone);

        return $owner !== null && $this->reachable($therapistId, $owner)->exists();
    }

    public function reachableFiles(int $therapistId, string $comparablePhone, int $limit): array
    {
        $owner = $this->owner($comparablePhone);

        if ($owner === null) {
            return [];
        }

        return $this->reachable($therapistId, $owner)
            ->with('user:id,first_name,last_name')
            ->orderByRaw('(user_id = ?) desc', [$owner->id])
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->map(fn (Patient $patient): array => [
                'id' => (int) $patient->id,
                'name' => trim((string) $patient->user?->fullName()),
                'fileNo' => trim((string) $patient->file_no),
                'own' => (int) $patient->user_id === (int) $owner->id,
            ])
            ->values()
            ->all();
    }

    public function removedFile(int $therapistId, int $patientId): ?array
    {
        return $this->summary(Patient::onlyTrashed()
            ->where('therapist_id', $therapistId)
            ->whereKey($patientId)
            ->with('user:id,first_name,last_name')
            ->first());
    }

    public function removedFileForPhone(int $therapistId, string $comparablePhone): ?array
    {
        $owner = $this->owner($comparablePhone);

        if ($owner === null) {
            return null;
        }

        // The owner's own removed file first, then a dependent's still linked to them, the latest removed first.
        return $this->summary(Patient::onlyTrashed()
            ->where('therapist_id', $therapistId)
            ->where(function (Builder $q) use ($owner): void {
                $q->where('user_id', $owner->id)
                    ->orWhereIn('id', GuardianPatient::query()
                        ->active()
                        ->where('guardian_user_id', $owner->id)
                        ->select('patient_id'));
            })
            ->with('user:id,first_name,last_name')
            ->orderByRaw('(user_id = ?) desc', [$owner->id])
            ->orderByDesc('deleted_at')
            ->orderByDesc('id')
            ->first());
    }

    public function maskedName(int $patientId): ?string
    {
        $patient = Patient::query()->with('user:id,first_name,last_name')->find($patientId);

        return $patient !== null ? BookingNameMasker::mask($patient->user?->first_name, $patient->user?->last_name) : null;
    }

    /**
     * @return array{id: int, userId: int, name: string, fileNo: string}|null
     */
    private function summary(?Patient $patient): ?array
    {
        return $patient === null ? null : [
            'id' => (int) $patient->id,
            'userId' => (int) $patient->user_id,
            'name' => trim((string) $patient->user?->fullName()),
            'fileNo' => trim((string) $patient->file_no),
        ];
    }

    /**
     * Oldest account wins when legacy rows share one phone_normalized, same rule as
     * BookingPhoneService::findPhoneOwner(). An empty phone still runs the query, and matches nothing.
     */
    private function owner(string $comparablePhone): ?User
    {
        return User::query()->where('phone_normalized', $comparablePhone !== '' ? $comparablePhone : '-')->orderBy('id')->first();
    }

    /**
     * @return Builder<Patient>
     */
    private function reachable(int $therapistId, User $owner): Builder
    {
        return Patient::query()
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
