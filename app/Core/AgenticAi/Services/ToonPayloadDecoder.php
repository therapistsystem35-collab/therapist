<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;
use HelgeSverre\Toon\Toon;
use Throwable;

final class ToonPayloadDecoder
{
    public function decode(string $toon): mixed
    {
        try {
            return Toon::decode($toon);
        } catch (Throwable) {
            throw new CaseAgentBriefCannotGenerateException;
        }
    }
}
