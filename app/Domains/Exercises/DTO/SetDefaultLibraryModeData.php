<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

final readonly class SetDefaultLibraryModeData
{
    public function __construct(
        public int $therapistUserId,
        public bool $enabled,
    ) {}
}
