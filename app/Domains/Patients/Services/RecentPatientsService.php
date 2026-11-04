<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Domains\Patients\DTO\Patient\RecentPatientData;
use App\Domains\Patients\Interface\IRecentPatientsRepository;
use App\Domains\Patients\Interface\IRecentPatientsService;
use App\Domains\Patients\Models\Patient;
use Illuminate\Contracts\Session\Session;

/**
 * Per-therapist "Recent patients" list for the Physio search bar.
 *
 * Session only (key scoped to the therapist's user id), patient ids only,
 * newest first. Dedupe is on the real id: EncryptedId gives a new token on
 * every encode, so tokens are never stored. Returned DTOs carry no profile
 * URL; the Action layer adds it (no Filament dependency here).
 */
final class RecentPatientsService implements IRecentPatientsService
{
    private const SESSION_KEY_PREFIX = 'physio.recent_patients.';

    public function __construct(
        private readonly IRecentPatientsRepository $repository,
        private readonly Session $session,
    ) {}

    public function record(int $therapistUserId, int $patientId): void
    {
        if ($therapistUserId <= 0 || $patientId <= 0) {
            return;
        }

        $stored = $this->session->get($this->key($therapistUserId));
        $next = array_slice(
            array_values(array_unique([$patientId, ...$this->sanitize($stored)])),
            0,
            $this->limit(),
        );

        if ($next === $stored) {
            return;
        }

        $this->session->put($this->key($therapistUserId), $next);
    }

    public function list(int $therapistUserId): array
    {
        if ($therapistUserId <= 0) {
            return [];
        }

        $stored = $this->session->get($this->key($therapistUserId));
        $ids = array_slice($this->sanitize($stored), 0, $this->limit());

        $openable = $ids === []
            ? collect()
            : $this->repository->findOpenableByIds($ids, $therapistUserId);

        $kept = array_values(array_filter(
            $ids,
            static fn (int $id): bool => $openable->has($id),
        ));

        if ($kept === []) {
            if ($stored !== null) {
                $this->session->forget($this->key($therapistUserId));
            }
        } elseif ($kept !== $stored) {
            $this->session->put($this->key($therapistUserId), $kept);
        }

        return array_map(
            fn (int $id): RecentPatientData => $this->toData($openable->get($id)),
            $kept,
        );
    }

    private function toData(Patient $patient): RecentPatientData
    {
        $name = $patient->user->fullName();
        $fileNo = trim((string) $patient->file_no);

        return new RecentPatientData(
            id: (int) $patient->id,
            displayName: $name !== '' ? $name : 'Unnamed patient',
            initials: $patient->user->initials(),
            fileNo: $fileNo !== '' ? $fileNo : null,
        );
    }

    /**
     * Positive unique ints in stored order; anything else in the slot is ignored.
     *
     * @return list<int>
     */
    private function sanitize(mixed $stored): array
    {
        if (! is_array($stored)) {
            return [];
        }

        $ids = [];
        foreach ($stored as $value) {
            if (is_int($value) && $value > 0 && ! in_array($value, $ids, true)) {
                $ids[] = $value;
            }
        }

        return $ids;
    }

    private function key(int $therapistUserId): string
    {
        return self::SESSION_KEY_PREFIX.$therapistUserId;
    }

    private function limit(): int
    {
        return max(1, (int) config('physio.recent_patients.limit', 5));
    }
}
