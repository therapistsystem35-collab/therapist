<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Exceptions;

use RuntimeException;

final class CaseAgentBriefLimitBelowUsageException extends RuntimeException
{
    public function __construct(int $used)
    {
        parent::__construct(
            $used > 0
                ? 'Limit cannot be below the '.$used.' requests already used.'
                : 'Limit must be at least 1.',
        );
    }
}
