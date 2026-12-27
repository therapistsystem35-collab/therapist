<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Admins;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Users\Models\User;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** An administrator account. */
#[MapOutputName(SnakeCaseMapper::class)]
final class AdminUserData extends Data
{
    public function __construct(
        public string $id,
        public string $firstName,
        public string $middleName,
        public string $lastName,
        public string $name,
        public string $initials,
        public string $email,
        public string $phone,
        public string $phoneDisplay,
        /** "Dec 20, 2026" */
        public ?string $createdAt,
    ) {}

    public static function forUser(User $user): self
    {
        return new self(
            id: EncryptedId::encode((int) $user->id),
            firstName: (string) $user->first_name,
            middleName: (string) ($user->middle_name ?? ''),
            lastName: (string) $user->last_name,
            name: $user->fullName(),
            initials: $user->initials(),
            email: (string) $user->email,
            phone: (string) ($user->phone ?? ''),
            phoneDisplay: app(PhoneDisplayFormatter::class)->format($user->phone),
            createdAt: $user->created_at?->toFormattedDateString(),
        );
    }
}
