<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;
use HelgeSverre\Toon\Toon;
use Throwable;

final class ToonPayloadEncoder
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function encode(array $payload): string
    {
        try {
            $encoded = Toon::encode($payload);
        } catch (Throwable) {
            throw new CaseAgentBriefCannotGenerateException;
        }

        if (! is_string($encoded) || trim($encoded) === '') {
            throw new CaseAgentBriefCannotGenerateException;
        }

        return $encoded;
    }
}
