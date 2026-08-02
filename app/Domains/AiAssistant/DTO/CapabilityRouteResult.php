<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\DTO;

use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Enums\RejectCode;

final readonly class CapabilityRouteResult
{
    public CopilotCapability $capability;

    public float $confidence;

    public ?RejectCode $rejectCode;

    public function __construct(
        CopilotCapability $capability,
        float $confidence,
        ?RejectCode $rejectCode = null,
    ) {
        $this->capability = $capability;
        $this->confidence = $confidence;
        $this->rejectCode = $capability === CopilotCapability::Reject
            ? ($rejectCode ?? RejectCode::OtherOfftopic)
            : null;
    }
}
