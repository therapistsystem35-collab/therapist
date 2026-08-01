<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Capabilities\RejectCapability;
use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\Enums\CopilotCapability;

it('returns the fixed refusal text', function (): void {
    $capability = new RejectCapability;
    $data = new CopilotMessageData(
        therapistId: 1,
        message: 'What is the weather?',
        pageClass: '',
        patientMode: false,
    );
    $route = new CapabilityRouteResult(CopilotCapability::Reject, 0.95);

    $reply = $capability->handle($data, $route);

    expect($reply->capability)->toBe(CopilotCapability::Reject)
        ->and($reply->confidence)->toBe(0.95)
        ->and($reply->text)->toBe(RejectCapability::REFUSAL_TEXT);
});
