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

    /** The message for a failed HTTP call to a case brief provider, by response status. */
    public static function messageForStatus(int $status): string
    {
        return match ($status) {
            401, 403 => 'The case brief service is not configured.',
            404 => 'The selected model is not available.',
            429 => 'The case brief service is rate limited. Try again shortly.',
            default => $status >= 400 && $status < 500
                ? 'The case brief service rejected the request.'
                : 'The case brief service is unavailable.',
        };
    }
}
