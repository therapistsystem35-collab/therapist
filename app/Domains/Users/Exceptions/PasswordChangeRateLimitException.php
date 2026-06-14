<?php

declare(strict_types=1);

namespace App\Domains\Users\Exceptions;

final class PasswordChangeRateLimitException extends \RuntimeException {}
