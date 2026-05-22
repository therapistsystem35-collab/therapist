<?php

declare(strict_types=1);

namespace App\Domains\Patients\Exceptions;

use RuntimeException;

final class PatientDocumentFileNotFoundException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Patient document file was not found in storage.');
    }
}
