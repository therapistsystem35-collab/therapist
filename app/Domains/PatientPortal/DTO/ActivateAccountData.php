<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\DTO;

final readonly class ActivateAccountData
{
    public function __construct(
        public string $token,
        public string $password,
        public string $passwordConfirmation,
    ) {}
}
