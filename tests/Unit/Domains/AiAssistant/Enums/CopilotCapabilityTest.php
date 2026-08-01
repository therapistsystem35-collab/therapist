<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Enums\CopilotCapability;

it('has the four router capability values', function (): void {
    expect(CopilotCapability::cases())->toHaveCount(4)
        ->and(CopilotCapability::Database->value)->toBe('database')
        ->and(CopilotCapability::UiHelp->value)->toBe('ui_help')
        ->and(CopilotCapability::Medical->value)->toBe('medical')
        ->and(CopilotCapability::Reject->value)->toBe('reject');
});

it('parses router values case-insensitively', function (): void {
    expect(CopilotCapability::tryFromRouterValue('Database'))->toBe(CopilotCapability::Database)
        ->and(CopilotCapability::tryFromRouterValue(' UI_HELP '))->toBe(CopilotCapability::UiHelp)
        ->and(CopilotCapability::tryFromRouterValue('unknown'))->toBeNull();
});
