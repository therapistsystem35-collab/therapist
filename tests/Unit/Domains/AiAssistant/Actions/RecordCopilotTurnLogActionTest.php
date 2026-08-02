<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Actions\RecordCopilotTurnLogAction;
use App\Domains\AiAssistant\DTO\RecordCopilotTurnLogData;
use App\Domains\AiAssistant\Models\AiAssistantTurnLog;
use Illuminate\Support\Str;

it('persists an encrypted turn log row', function (): void {
    $sessionId = (string) Str::uuid();

    $log = app(RecordCopilotTurnLogAction::class)->execute(new RecordCopilotTurnLogData(
        chatSessionId: $sessionId,
        therapistId: 42,
        prompt: 'Find patient P-0001',
        response: 'Name: Ali',
        promptTokens: 100,
        responseTokens: 40,
        totalTokens: 140,
        durationMs: 850,
        toolDomain: 'patients',
        toolsLoaded: 8,
        llmCalls: 2,
        toolProfile: 'basic',
        toolSchemaTokens: 280,
        toolResultTokens: 120,
        responseStrategy: 'direct',
    ));

    expect($log)->toBeInstanceOf(AiAssistantTurnLog::class);

    $fresh = AiAssistantTurnLog::query()->findOrFail($log->id);

    expect($fresh->chat_session_id)->toBe($sessionId)
        ->and($fresh->therapist_id)->toBe(42)
        ->and($fresh->prompt)->toBe('Find patient P-0001')
        ->and($fresh->response)->toBe('Name: Ali')
        ->and($fresh->prompt_tokens)->toBe(100)
        ->and($fresh->response_tokens)->toBe(40)
        ->and($fresh->total_tokens)->toBe(140)
        ->and($fresh->duration_ms)->toBe(850)
        ->and($fresh->tool_domain)->toBe('patients')
        ->and($fresh->tools_loaded)->toBe(8)
        ->and($fresh->llm_calls)->toBe(2)
        ->and($fresh->tool_profile)->toBe('basic')
        ->and($fresh->tool_schema_tokens)->toBe(280)
        ->and($fresh->tool_result_tokens)->toBe(120)
        ->and($fresh->response_strategy)->toBe('direct');
});

it('skips recording when chat session id is empty', function (): void {
    $log = app(RecordCopilotTurnLogAction::class)->execute(new RecordCopilotTurnLogData(
        chatSessionId: '',
        therapistId: 1,
        prompt: 'x',
        response: 'y',
        promptTokens: 0,
        responseTokens: 0,
        totalTokens: 0,
        durationMs: 0,
    ));

    expect($log)->toBeNull()
        ->and(AiAssistantTurnLog::query()->count())->toBe(0);
});
