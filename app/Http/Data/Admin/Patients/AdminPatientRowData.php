<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Patients;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Presenters\AdminPatientListStatus;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Users\Models\User;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A patient account in the admin list (by its first patient row). */
#[MapOutputName(SnakeCaseMapper::class)]
final class AdminPatientRowData extends Data
{
    public function __construct(
        public ?string $id,
        public string $name,
        public string $initials,
        public string $fileNo,
        public string $email,
        public string $phoneDisplay,
        /** Whose phone is shown when it is not the patient's own (guardian), else null. */
        public ?string $phoneKind,
        public string $caseStatus,
        public string $caseVariant,
        public bool $isActive,
        public int $relationshipCount,
        public ?AdminPatientTherapistData $therapist,
    ) {}

    public static function forUser(User $user): self
    {
        $record = $user->patients->first();
        $status = AdminPatientListStatus::fromUser($user);
        $name = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));

        return new self(
            id: $record !== null ? EncryptedId::encode((int) $record->id) : null,
            name: $name !== '' ? $name : '—',
            initials: $user->initials() !== '' ? $user->initials() : '—',
            fileNo: $record->file_no ?? '—',
            email: $user->email ?? '—',
            phoneDisplay: app(PhoneDisplayFormatter::class)->format($status->contactPhone, '—'),
            phoneKind: $status->phoneKind,
            caseStatus: $status->caseStatus,
            caseVariant: $status->caseVariant,
            isActive: (bool) $user->is_active,
            relationshipCount: $user->patients->count(),
            therapist: AdminPatientTherapistData::forTherapist($record?->therapist),
        );
    }
}
