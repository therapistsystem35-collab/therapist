<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\Support\BookingNameMasker;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\AccountBookingCodeService;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Which patient files of one therapist a phone may book for (spec 7.2 step 4, 11.1 step 4.1), by phone and
 * booking code. Pure read. Patients of other therapists are never matched.
 *
 * Reads Patient and GuardianPatient directly, the same way BookingPhoneService::findPhoneOwner()
 * reads User. Patients of other therapists are never returned or counted (edges 44, 49). Guardian
 * links count only while `revoked_at` is null. Soft deleted patients never match: the removedFile
 * reads are the only ones that see them, so the accept dialog can offer to restore one (edge 35).
 */
final class ReturningPatientMatcher
{
    public function __construct(private readonly AccountBookingCodeService $codes) {}

    /**
     * The code match (spec 7.2 step 4, HUS-90). Phone first: the account is found by the phone (oldest
     * account rule), then the typed code is compared with that account's own hash in constant time. The
     * account is never looked up from the code. The files it may book for at this therapist are the
     * account's own non deleted file and the dependents' files with an active guardian link.
     * Null for every other case, for the same work (owner, hash compare, reachable files, first names),
     * so neither the answer nor its timing says which part was wrong.
     *
     * @return array{accountId: int, fingerprint: string, files: list<array{id: int, firstName: string}>}|null
     */
    public function matchAccount(int $therapistId, string $comparablePhone, string $bookingCode): ?array
    {
        $owner = $this->owner($comparablePhone);
        $verified = $this->codes->verify($owner, $bookingCode);
        $files = $this->firstNames($this->reachable($therapistId, $owner ?? new User(['id' => 0]))
            ->orderByRaw('(user_id = ?) desc', [(int) ($owner?->id ?? 0)])
            ->orderBy('id')
            ->get(['id', 'user_id']));

        if (! $verified || $owner === null || $files === []) {
            return null;
        }

        return [
            'accountId' => (int) $owner->id,
            'fingerprint' => $this->codes->fingerprint($owner->booking_code_hash),
            'files' => $files,
        ];
    }

    /**
     * The reachable files by first name, for the "Who is this booking for?" screen. Own file first, then
     * dependents. Empty when the phone has no account or no file here.
     *
     * @return list<array{id: int, firstName: string}>
     */
    public function reachableFirstNames(int $therapistId, string $comparablePhone): array
    {
        $owner = $this->owner($comparablePhone);

        if ($owner === null) {
            return [];
        }

        return $this->firstNames($this->reachable($therapistId, $owner)
            ->orderByRaw('(user_id = ?) desc', [(int) $owner->id])
            ->orderBy('id')
            ->get(['id', 'user_id']));
    }

    /**
     * The re-check at the choice screen and at submit, under the same phone: the code of the account is still
     * the one that matched (fingerprint of its stored hash), and the file is reachable from the phone right
     * now. A client sent patient id is never trusted: it must be one of the reachable files. With no id, the
     * one reachable file when there is exactly one, else null.
     */
    public function verifyAtSubmit(int $therapistId, string $comparablePhone, string $fingerprint, ?int $patientId): ?int
    {
        $owner = $this->owner($comparablePhone);

        if ($owner === null || ! $owner->isPatient() || blank($owner->booking_code_hash)
            || ! hash_equals($this->codes->fingerprint($owner->booking_code_hash), $fingerprint)) {
            return null;
        }

        $ids = $this->reachable($therapistId, $owner)->orderBy('id')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();

        if ($patientId === null) {
            return count($ids) === 1 ? $ids[0] : null;
        }

        return in_array($patientId, $ids, true) ? $patientId : null;
    }

    /**
     * The patient is reachable from the phone right now (this therapist, not soft deleted, own file of
     * the phone owner or active guardian link). The re-check at confirm and accept.
     */
    public function isCandidate(int $therapistId, string $comparablePhone, int $patientId): bool
    {
        $owner = $this->owner($comparablePhone);

        if ($owner === null) {
            return false;
        }

        return $this->reachable($therapistId, $owner)->whereKey($patientId)->exists();
    }

    /**
     * The phone owner has a file with this therapist: their own non deleted patients row, or an active
     * guardian link to a non deleted patient of this therapist. A new patient request on such a phone is
     * still saved as pending, and the therapist sees the file on it (spec 7.2). Patients of other
     * therapists never count. Pure read.
     */
    public function phoneHasFile(int $therapistId, string $comparablePhone): bool
    {
        $owner = $this->owner($comparablePhone);

        return $owner !== null && $this->reachable($therapistId, $owner)->exists();
    }

    /**
     * The live files of this therapist the phone reaches (the owner's own first, then dependents through an
     * active guardian link), for the pending sheet and the accept choices. Only ever this therapist's
     * patients, never another therapist's, never an account without a file here, never a soft deleted file.
     *
     * @return list<array{id: int, name: string, fileNo: string, own: bool}>
     */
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

    /**
     * The patient when it is a soft deleted file of this therapist (edge 35), else null.
     *
     * @return array{id: int, userId: int, name: string, fileNo: string}|null
     */
    public function removedFile(int $therapistId, int $patientId): ?array
    {
        return $this->summary(Patient::onlyTrashed()
            ->where('therapist_id', $therapistId)
            ->whereKey($patientId)
            ->with('user:id,first_name,last_name')
            ->first());
    }

    /**
     * The soft deleted file of this therapist the phone would reach if it were live: the owner's own, else
     * a dependent's whose guardian link to the owner is still active. Null when there is none.
     *
     * @return array{id: int, userId: int, name: string, fileNo: string}|null
     */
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

    /**
     * The file's name masked, for example "Ah***d N.", or null when the patient does not exist.
     */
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
     * First names only (phone and code are already proven). One query whatever the list holds.
     *
     * @param  Collection<int, Patient>  $files
     * @return list<array{id: int, firstName: string}>
     */
    private function firstNames(Collection $files): array
    {
        $names = User::query()->whereIn('id', $files->pluck('user_id')->all())->pluck('first_name', 'id');

        return $files->map(fn (Patient $patient): array => [
            'id' => (int) $patient->id,
            'firstName' => trim((string) ($names[$patient->user_id] ?? '')),
        ])->values()->all();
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
