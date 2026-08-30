<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Exceptions;

use RuntimeException;

class LocationHasFutureAppointmentsException extends RuntimeException
{
    public function __construct(string $message = 'This location has future appointments and cannot be deleted.')
    {
        parent::__construct($message);
    }
}
