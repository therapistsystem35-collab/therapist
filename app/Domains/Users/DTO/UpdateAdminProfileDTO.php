<?php

declare(strict_types=1);

namespace App\Domains\Users\DTO;

final class UpdateAdminProfileDTO
{
    public function __construct(
        public readonly string $email,
        public readonly string $phone,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            email: (string) ($data['email'] ?? ''),
            phone: (string) ($data['phone'] ?? ''),
        );
    }
}
