<?php

declare(strict_types=1);

namespace App\Domains\Storage\Exceptions;

use RuntimeException;

class QuotaBelowCurrentUsageException extends RuntimeException
{
}
