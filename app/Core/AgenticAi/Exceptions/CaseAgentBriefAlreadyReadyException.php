<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Exceptions;

use RuntimeException;

final class CaseAgentBriefAlreadyReadyException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('A case brief already exists for this case.');
    }
}
