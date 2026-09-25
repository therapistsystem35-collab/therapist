<?php

declare(strict_types=1);

namespace App\Core\Security\DTO;

final readonly class TurnstileVerificationResult
{
    /**
     * @param  list<string>  $errorCodes
     */
    public function __construct(
        public bool $success,
        public array $errorCodes = [],
    ) {
    }
}
