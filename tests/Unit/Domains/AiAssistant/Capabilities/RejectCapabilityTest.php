<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Capabilities\RejectCapability;
use App\Domains\AiAssistant\Capabilities\Reject\RefusalCopy;
use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Enums\RejectCode;

it('welcomes short greetings instead of refusing', function (string $message): void {
    $capability = new RejectCapability;
    $data = new CopilotMessageData(
        therapistId: 1,
        message: $message,
        pageClass: '',
        patientMode: false,
    );
    $route = new CapabilityRouteResult(CopilotCapability::Reject, 0.9);

    $reply = $capability->handle($data, $route);

    expect($reply->text)->toBe(\App\Domains\AiAssistant\Support\DetectGreetingIntent::reply($message));
})->with([
    'hello',
    'Hi!',
    'hey there',
    'good morning',
    'thanks',
]);

it('returns the refusal text for out-of-scope requests', function (): void {
    $capability = new RejectCapability;
    $data = new CopilotMessageData(
        therapistId: 1,
        message: 'What is the weather?',
        pageClass: '',
        patientMode: false,
    );
    $route = new CapabilityRouteResult(CopilotCapability::Reject, 0.95, RejectCode::Weather);

    $reply = $capability->handle($data, $route);

    expect($reply->capability)->toBe(CopilotCapability::Reject)
        ->and($reply->confidence)->toBe(0.95)
        ->and($reply->text)->toBe(RefusalCopy::for(RejectCode::Weather));
});

it('uses the mutation refusal template when route rejects with mutation', function (): void {
    $capability = new RejectCapability;
    $data = new CopilotMessageData(
        therapistId: 1,
        message: 'Delete this patient for me',
        pageClass: '',
        patientMode: false,
    );
    $route = new CapabilityRouteResult(CopilotCapability::Reject, 0.99, RejectCode::Mutation);

    $reply = $capability->handle($data, $route);

    expect($reply->text)->toBe(RefusalCopy::for(RejectCode::Mutation))
        ->and($reply->text)->toContain(RefusalCopy::MUTATION_EXTRA);
});
