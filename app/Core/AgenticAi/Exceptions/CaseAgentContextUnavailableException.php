<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Exceptions;

use RuntimeException;

final class CaseAgentContextUnavailableException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Case agent context is not available for this patient and case.');
    }
}
