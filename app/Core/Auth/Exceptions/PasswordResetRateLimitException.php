<?php

declare(strict_types=1);

namespace App\Core\Auth\Exceptions;

use RuntimeException;

final class PasswordResetRateLimitException extends RuntimeException
{
}
