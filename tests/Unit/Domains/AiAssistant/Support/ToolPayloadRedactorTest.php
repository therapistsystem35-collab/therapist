<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Support\ToolPayloadRedactor;

it('keeps only allowlisted top-level keys', function (): void {
    $result = ToolPayloadRedactor::redact([
        'count' => 3,
        'secret_note' => 'nope',
        'status' => 'active',
    ], ['count', 'status']);

    expect($result)->toBe([
        'count' => 3,
        'status' => 'active',
    ]);
});

it('strips denylisted keys even without an allowlist', function (): void {
    $result = ToolPayloadRedactor::redact([
        'id' => 1,
        'password' => 'secret',
        'path' => '/tmp/x',
        'trace' => 'stack',
        'name' => 'ok',
    ]);

    expect($result)->toBe([
        'id' => 1,
        'name' => 'ok',
    ]);
});
