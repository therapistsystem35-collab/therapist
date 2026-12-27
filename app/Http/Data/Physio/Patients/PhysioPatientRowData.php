<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Patients;

use App\Core\Support\EncryptedId;
use App\Domains\PatientPortal\Enums\TherapistPortalStatus;
use App\Domains\PatientPortal\Support\TherapistPortalStatusResolver;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One row of the physio patients list. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PhysioPatientRowData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $initials,
        public string $phone,
        public ?string $email,
        public string $portalLabel,
        public string $portalVariant,
        public bool $hasOpenCase,
        public bool $isPinned,
    ) {}

    public static function forPatient(Patient $patient): self
    {
        $account = $patient->user;
        $parts = array_filter([
            $account?->first_name,
            ($account?->middle_name !== null && trim((string) $account->middle_name) !== '') ? $account->middle_name : null,
            $account?->last_name,
        ], static fn (mixed $part): bool => is_string($part) && trim($part) !== '');
        $first = trim((string) ($account->first_name ?? ''));
        $last = trim((string) ($account->last_name ?? ''));
        $initials = mb_strtoupper(mb_substr($first, 0, 1)).mb_strtoupper(mb_substr($last, 0, 1));
        $status = $account !== null
            ? app(TherapistPortalStatusResolver::class)->resolveForPatientUser($account)
            : TherapistPortalStatus::NotActivated;
        $email = trim((string) ($account->email ?? ''));

        return new self(
            id: EncryptedId::encode((int) $patient->id),
            name: trim(implode(' ', $parts)),
            initials: $initials !== '' ? $initials : '?',
            phone: app(PhoneDisplayFormatter::class)->format($account?->phone),
            email: $email !== '' ? $email : null,
            portalLabel: $status->label(),
            portalVariant: $status->badgeVariant(),
            hasOpenCase: (bool) ($patient->has_open_case ?? false),
            isPinned: (bool) $patient->is_pinned,
        );
    }
}
