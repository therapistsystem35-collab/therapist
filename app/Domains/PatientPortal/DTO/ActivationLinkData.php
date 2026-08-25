<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\DTO;

final readonly class ActivationLinkData
{
    public function __construct(
        public string $url,
        public string $token,
    ) {}
}
