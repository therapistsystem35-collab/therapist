<?php

declare(strict_types=1);

namespace App\Domains\Users\DTO;

final class CreateAdminUserData
{
    public function __construct(
        public readonly string $firstName,
        public readonly ?string $middleName,
        public readonly string $lastName,
        public readonly string $email,
        public readonly string $phone,
        public readonly string $password,
        public readonly int $actorId,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $middleName = trim((string) ($data['middle_name'] ?? ''));

        return new self(
            firstName: trim((string) ($data['first_name'] ?? '')),
            middleName: $middleName === '' ? null : $middleName,
            lastName: trim((string) ($data['last_name'] ?? '')),
            email: trim((string) ($data['email'] ?? '')),
            phone: trim((string) ($data['phone'] ?? '')),
            password: (string) ($data['password'] ?? ''),
            actorId: (int) ($data['actor_id'] ?? 0),
        );
    }
}
