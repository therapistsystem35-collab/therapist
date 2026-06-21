<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Exceptions;

use RuntimeException;

final class ActivationTokenExpiredException extends RuntimeException
{
}
