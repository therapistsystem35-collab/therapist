<?php

declare(strict_types=1);

use App\Core\AgenticAi\Services\CaseAgentRequestOneParser;

it('parses tool_calls and safety from message content JSON', function (): void {
    $parsed = app(CaseAgentRequestOneParser::class)->parse([
        'choices' => [[
            'message' => [
                'content' => json_encode([
                    'request_n' => 1,
                    'safety_attention' => 'review',
                    'tool_calls' => [
                        [
                            'type' => 'function',
                            'function' => [
                                'name' => 'get_doc_07_red_flags_and_precautions_general',
                                'arguments' => ['reason' => 'safety'],
                            ],
                        ],
                    ],
                ], JSON_THROW_ON_ERROR),
            ],
        ]],
    ]);

    expect($parsed['safety_attention'])->toBe('review')
        ->and($parsed['tool_calls'][0]['function']['name'])->toBe('get_doc_07_red_flags_and_precautions_general');
});

it('falls back to native OpenAI tool_calls when content is not JSON', function (): void {
    $parsed = app(CaseAgentRequestOneParser::class)->parse([
        'choices' => [[
            'message' => [
                'content' => 'not json',
                'tool_calls' => [
                    [
                        'type' => 'function',
                        'function' => [
                            'name' => 'get_doc_12_ai_rules',
                            'arguments' => '{"reason":"rules"}',
                        ],
                    ],
                ],
            ],
        ]],
    ]);

    expect($parsed['safety_attention'])->toBe('none')
        ->and($parsed['tool_calls'][0]['function']['name'])->toBe('get_doc_12_ai_rules')
        ->and($parsed['tool_calls'][0]['function']['arguments']['reason'])->toBe('rules');
});
