<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use RuntimeException;

/**
 * Maps to tool JSON { "error": "not_found_or_forbidden" } — no existence leak.
 */
final class ToolAuthorizationException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('not_found_or_forbidden');
    }
}
