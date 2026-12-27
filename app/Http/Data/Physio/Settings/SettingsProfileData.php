<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use App\Domains\Users\Enums\Gender;
use App\Domains\Users\Models\User;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The profile tab's form; the names are the 422 keys. */
#[MapOutputName(SnakeCaseMapper::class)]
final class SettingsProfileData extends Data
{
    public function __construct(
        public string $firstName,
        public string $middleName,
        public string $lastName,
        public string $email,
        public string $phone,
        public string $gender,
    ) {}

    public static function forUser(User $user): self
    {
        return new self(
            firstName: (string) $user->first_name,
            middleName: (string) ($user->middle_name ?? ''),
            lastName: (string) $user->last_name,
            email: (string) $user->email,
            phone: (string) ($user->phone ?? ''),
            gender: Gender::tryFromLoose($user->gender)->value ?? '',
        );
    }
}
