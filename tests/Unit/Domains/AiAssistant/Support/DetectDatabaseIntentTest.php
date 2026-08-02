<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Support\DetectDatabaseIntent;

it('detects clear patient file / lookup questions as database', function (string $message): void {
    expect(DetectDatabaseIntent::matches($message))->toBeTrue();
})->with([
    'can you get info for me about patient with file nb P-0001',
    'How many active patients do I have?',
    'Show patient details for file P-0042',
    "What's on today's appointments?",
]);

it('does not treat mutations or medical questions as database intent', function (string $message): void {
    expect(DetectDatabaseIntent::matches($message))->toBeFalse();
})->with([
    'Delete patient Ahmed for me',
    'What dose of ibuprofen should my patient take?',
    'Explain tennis elbow for patient education',
    'hello',
]);
