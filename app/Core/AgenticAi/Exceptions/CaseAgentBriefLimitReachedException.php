<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Exceptions;

use RuntimeException;

final class CaseAgentBriefLimitReachedException extends RuntimeException
{
    public function __construct(int $limit)
    {
        parent::__construct('You have used all '.$limit.' case brief requests.');
    }
}
