<?php

declare(strict_types=1);

namespace App\Core\Support;

use RuntimeException;

final class CustomDateRangeException extends RuntimeException
{
    public function __construct(
        public readonly string $title,
        string $message,
    ) {
        parent::__construct($message);
    }
}
