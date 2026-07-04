<?php

declare(strict_types=1);

namespace App\Domains\Patients\Exceptions;

use RuntimeException;

final class PatientLimitExceededException extends RuntimeException
{
}
