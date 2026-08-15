<?php

declare(strict_types=1);

namespace App\Domains\Users\Exceptions;

final class AdminUserNotFoundException extends \RuntimeException
{
    public function __construct(string $message = 'Admin user not found.')
    {
        parent::__construct($message);
    }
}
