<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Exceptions;

use RuntimeException;

final class CaseAgentBriefNotEnabledException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Case brief is not enabled for this account.');
    }
}
