<?php

declare(strict_types=1);

namespace App\Domains\Patients\Exceptions;

use RuntimeException;

class ClinicalHistoryRequiredFieldException extends RuntimeException
{
    public function __construct(string $message)
    {
        parent::__construct($message);
    }
}
