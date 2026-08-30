<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Exceptions;

use RuntimeException;

class CannotDeleteLastLocationException extends RuntimeException
{
    public function __construct(string $message = 'The last remaining location cannot be deleted.')
    {
        parent::__construct($message);
    }
}
