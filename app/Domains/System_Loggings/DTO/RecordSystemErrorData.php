<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\DTO;

readonly class RecordSystemErrorData
{
    public function __construct(
        public string $messageStackTrace,
        public ?string $url,
        public ?int $userId,
    ) {}
}
