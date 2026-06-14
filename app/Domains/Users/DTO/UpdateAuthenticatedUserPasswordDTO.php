<?php

declare(strict_types=1);

namespace App\Domains\Users\DTO;

final class UpdateAuthenticatedUserPasswordDTO
{
    public function __construct(
        public readonly string $password,
        public readonly string $passwordConfirmation,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            password: (string) ($data['password'] ?? ''),
            passwordConfirmation: (string) ($data['password_confirmation'] ?? $data['confirm_password'] ?? ''),
        );
    }
}
