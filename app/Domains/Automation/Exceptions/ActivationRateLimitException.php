<?php

declare(strict_types=1);

namespace App\Domains\Automation\Exceptions;

use RuntimeException;

final class ActivationRateLimitException extends RuntimeException {}
