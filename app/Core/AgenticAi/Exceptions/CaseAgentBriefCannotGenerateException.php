<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Exceptions;

use RuntimeException;

final class CaseAgentBriefCannotGenerateException extends RuntimeException
{
    public function __construct(string $message = 'The case brief could not be generated. Try again.')
    {
        parent::__construct($message);
    }
}
