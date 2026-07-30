<?php

declare(strict_types=1);

namespace App\Domains\Finance\Exceptions;

use RuntimeException;

class SystemCategoryNotFoundException extends RuntimeException
{
    public function __construct(string $name)
    {
        parent::__construct("System category \"{$name}\" was not found.");
    }
}
