<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Exceptions;

use RuntimeException;

class CannotDeleteDefaultLocationException extends RuntimeException
{
    public function __construct(string $message = 'The default location cannot be deleted until another location is made default.')
    {
        parent::__construct($message);
    }
}
