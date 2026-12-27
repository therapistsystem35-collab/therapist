<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Portal;

use App\Core\Support\EncryptedId;
use App\Domains\PatientPortal\DTO\PatientHomeData;
use App\Domains\PatientPortal\Jobs\AutoDeclineStalePendingReportsAccessJob;
use App\Domains\PatientPortal\Support\ReportsAccessCountdown;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Users\Models\User;
use App\Http\Resources\Patient\PortalKey;
use Illuminate\Http\Request;
use Spatie\LaravelData\Data;

/** GET /api/patient/home: the patient portal home. */
final class PatientHomeViewData extends Data
{
    /**
     * @param  list<HomePersonData>  $people
     * @param  list<HomeNoticeData>  $notices
     * @param  list<HomeRelationshipData>  $relationships  active first
     */
    public function __construct(
        public bool $bookingEnabled,
        public array $people,
        public ?HomeGuardianData $guardian,
        public array $notices,
        public bool $canBook,
        public HomeStatsData $stats,
        public array $relationships,
    ) {}

    public static function forHome(PatientHomeData $home, User $viewer, bool $canBook, PhoneDisplayFormatter $phones, Request $request): self
    {
        $viewerId = (int) $viewer->id;
        $ward = $home->visible->first(static fn (Patient $patient): bool => (int) $patient->user_id !== $viewerId);
        $firstName = trim((string) ($ward->user->first_name ?? ''));

        return new self(
            bookingEnabled: (bool) config('booking.enabled'),
            people: $home->visible->unique('user_id')->map(static fn (Patient $patient): HomePersonData => new HomePersonData(
                key: PortalKey::make($request, 'person', (int) $patient->user_id),
                name: trim((string) $patient->user?->fullName()),
                self: (int) $patient->user_id === $viewerId,
                patientId: EncryptedId::encode((int) $patient->id),
            ))->values()->all(),
            guardian: $firstName !== '' ? new HomeGuardianData($firstName) : null,
            notices: $home->notices->map(static fn (array $item): HomeNoticeData => new HomeNoticeData(
                personKey: PortalKey::make($request, 'person', (int) $item['patient']->user_id),
                patientId: EncryptedId::encode((int) $item['patient']->id),
                title: (string) $item['notice']->title,
                message: (string) ($item['notice']->message ?? ''),
            ))->values()->all(),
            canBook: $canBook,
            stats: new HomeStatsData(
                therapists: $home->visible->reject(static fn (Patient $row): bool => $row->reports_access_status === PatientReportsAccessStatus::Declined)->unique('therapist_id')->count(),
                active: count($home->activeIds),
                files: $home->files,
            ),
            relationships: $home->visible
                ->filter(static fn (Patient $patient): bool => $patient->reports_access_status !== PatientReportsAccessStatus::Declined)
                ->sortByDesc(static fn (Patient $patient): bool => in_array((int) $patient->id, $home->activeIds, true))
                ->values()
                ->map(static fn (Patient $patient): HomeRelationshipData => self::relationship($home, $patient, $phones, $request))
                ->all(),
        );
    }

    private static function relationship(PatientHomeData $home, Patient $patient, PhoneDisplayFormatter $phones, Request $request): HomeRelationshipData
    {
        $latest = $home->latestExercises[$patient->id] ?? null;
        $countdown = $home->countdowns[(int) $patient->id] ?? null;
        [$countdownValue, $countdownUnit] = self::countdownParts($patient, $countdown);

        return new HomeRelationshipData(
            personKey: PortalKey::make($request, 'person', (int) $patient->user_id),
            therapistKey: PortalKey::make($request, 'therapist', (int) $patient->therapist_id),
            patientName: $patient->user?->fullName(),
            latest: $latest ? new HomeLatestSessionData(
                date: $latest->session_date->toDateString(),
                caseId: EncryptedId::encode((int) $latest->injury_id),
                sessionId: EncryptedId::encode((int) $latest->id),
                title: $latest->injury?->title,
            ) : null,
            encryptedId: EncryptedId::encode((int) $patient->id),
            status: $patient->reports_access_status->value,
            therapist: PortalTherapistData::forTherapist($patient->therapist, $phones, displayWhenEmpty: true),
            isActive: in_array((int) $patient->id, $home->activeIds, true),
            caseCount: (int) ($home->caseCounts[(int) $patient->id] ?? 0),
            countdownValue: $countdownValue,
            countdownUnit: $countdownUnit,
            expired: $countdown === ReportsAccessCountdown::EXPIRED,
        );
    }

    /**
     * Time left to approve as a number and unit (same rounding as ReportsAccessCountdown::label), null once expired
     * or when the viewer sees no countdown.
     *
     * @return array{0: int|null, 1: string|null}
     */
    private static function countdownParts(Patient $patient, ?string $countdown): array
    {
        if ($countdown === null || $countdown === ReportsAccessCountdown::EXPIRED || $patient->pending_since === null) {
            return [null, null];
        }

        $expiresAt = $patient->pending_since->copy()->addDays(AutoDeclineStalePendingReportsAccessJob::STALE_AFTER_DAYS);
        $diffSeconds = (int) now()->diffInSeconds($expiresAt);
        $diffMinutes = (int) ceil($diffSeconds / 60);

        if ($diffMinutes < 60) {
            return [$diffMinutes, 'minute'];
        }

        $diffHours = (int) ceil($diffSeconds / 3600);

        if ($diffHours < 48) {
            return [$diffHours, 'hour'];
        }

        return [(int) ceil($diffSeconds / 86400), 'day'];
    }
}
