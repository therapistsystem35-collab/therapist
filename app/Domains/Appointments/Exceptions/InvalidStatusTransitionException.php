<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Exceptions;

use RuntimeException;

class InvalidStatusTransitionException extends RuntimeException
{
}
